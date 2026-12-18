<?php

use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Payments\Application\Actions\CustomerBalance;
use App\Modules\Payments\Application\Actions\RecordEntry;
use App\Modules\Payments\Application\Actions\RecordReservationPayment;
use App\Modules\Payments\Application\Actions\VoidEntry;
use App\Modules\Payments\Domain\Enums\AccountKind;
use App\Modules\Payments\Domain\Enums\EntryStatus;
use App\Modules\Payments\Domain\Enums\EntryType;
use App\Modules\Payments\Domain\Models\PaymentAccount;
use App\Modules\Payments\Domain\Models\PaymentEntry;
use App\Modules\Rentals\Application\Actions\CloseRental;
use App\Modules\Rentals\Domain\Models\RentalContract;
use App\Modules\Reservations\Application\Actions\CancelReservation;
use App\Modules\Reservations\Domain\Models\BranchReservationSettings;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2027, 1, 10)->setTime(8, 0));
    Notification::fake();
});

function contractAccount(RentalContract $c): PaymentAccount
{
    return PaymentAccount::query()->withoutGlobalScopes()->where('contract_id', $c->id)->firstOrFail();
}

/** Pagamento pela Action (dados já validados). */
function pay(PaymentAccount $a, $by, string $type, int $amount, array $overrides = []): PaymentEntry
{
    return app(RecordEntry::class)->handle($a, [
        'type' => $type, 'amount' => $amount, 'method' => $type === 'deposit_applied' ? null : 'cash', 'branch_id' => $a->branch_id, ...$overrides,
    ], $by);
}

/** Contrato em curso a partir de uma reserva de 3 dias, com pré-pagamento opcional. */
function paidContract(array $ctx, int $prepayment = 0, array $checkOut = []): RentalContract
{
    $reservation = reserve($ctx, inHours(24), inHours(96));
    if ($prepayment > 0) {
        app(RecordReservationPayment::class)->handle($reservation->id, [
            'amount' => $prepayment, 'method' => 'transfer', 'reference' => 'TRF-1', 'branch_id' => $ctx['branch']->id,
        ], $ctx['agent']);
    }
    test()->travel(24)->hours();

    return checkOutContract($ctx, openFromReservation($ctx, $reservation), $ctx['vehicles'][0], $checkOut);
}

// T-02 / CA-02
test('check-out opens the contract account and records the deposit received', function () {
    $ctx = rentalSetup();
    $contract = paidContract($ctx, 0, ['deposit_method' => 'card', 'deposit_reference' => 'TPA-123']);

    $account = contractAccount($contract);
    $entry = PaymentEntry::query()->withoutGlobalScopes()->where('account_id', $account->id)->sole();

    expect($account->kind)->toBe(AccountKind::Contract)
        ->and($account->amount)->toBe((int) $contract->quote['total'])
        ->and($account->final)->toBeFalse()
        ->and($account->deposit_held)->toBe($contract->deposit_amount)
        ->and($contract->deposit_amount)->toBe(kz(150000))
        ->and($entry->type)->toBe(EntryType::DepositIn)
        ->and($entry->method?->value)->toBe('card')
        ->and($entry->reference)->toBe('TPA-123')
        ->and($entry->number)->toMatch('/^[A-Z0-9-]+-PG-2027-000001$/');
});

// T-01 / CA-01: o pré-pagamento da reserva conta no contrato; o fecho torna a conta final.
test('reservation prepayment counts on the contract and closing makes the balance final', function () {
    $ctx = rentalSetup();
    $contract = paidContract($ctx, kz(30000));
    $account = contractAccount($contract);

    expect($account->reservation_id)->toBe($contract->reservation_id)
        ->and($account->paid)->toBe(kz(30000))
        ->and($account->balance)->toBe((int) $contract->quote['total'] - kz(30000));

    $this->travel(72)->hours();
    $returned = checkInContract($ctx, $contract, 100);
    expect(contractAccount($contract)->amount)->toBe($returned->total)
        ->and(contractAccount($contract)->final)->toBeFalse();

    $manager = userWithRole(Role::BranchManager, [$ctx['branch']]);
    app(CloseRental::class)->handle($returned, [], $manager, true);
    $account = contractAccount($contract);

    expect($account->final)->toBeTrue()
        ->and($account->balance)->toBe($returned->total - kz(30000))
        ->and(app(CustomerBalance::class)->handle($ctx['customer']->id))
        ->toBe([['currency' => 'AOA', 'debt' => $returned->total - kz(30000), 'credit' => 0]]);
});

// T-01 / CA-03 / CA-04: usar a caução para abater o saldo e devolver o resto.
test('deposit covers the balance up to its value and the rest is returned', function () {
    $ctx = rentalSetup();
    $contract = paidContract($ctx);
    $this->travel(72)->hours();
    checkInContract($ctx, $contract, 100);
    $account = contractAccount($contract);
    $balance = $account->balance;
    $held = $account->deposit_held;
    expect($balance)->toBeGreaterThan(0)->toBeLessThan($held);

    expect(fn () => pay($account, $ctx['agent'], 'deposit_applied', $balance + 1))
        ->toThrow(ValidationException::class, 'O saldo do contrato é');

    pay($account, $ctx['agent'], 'deposit_applied', $balance);
    $account->refresh();
    expect($account->balance)->toBe(0)->and($account->deposit_held)->toBe($held - $balance)->and($account->applied)->toBe($balance);

    expect(fn () => pay($account, $ctx['agent'], 'deposit_out', $held - $balance + 1))
        ->toThrow(ValidationException::class, 'A caução disponível é');

    pay($account, $ctx['agent'], 'deposit_out', $held - $balance);
    expect($account->refresh()->deposit_held)->toBe(0)->and($account->balance)->toBe(0);
});

// T-03 / CA-05: a conta fica bloqueada; o segundo pedido vê a caução já devolvida e é recusado.
test('the same deposit cannot be returned twice', function () {
    $ctx = rentalSetup();
    $account = contractAccount(paidContract($ctx));
    $held = $account->deposit_held;

    pay($account, $ctx['agent'], 'deposit_out', $held);
    expect(fn () => pay($account, $ctx['agent'], 'deposit_out', $held))->toThrow(ValidationException::class, 'A caução disponível é 0,00 AOA');
    expect(PaymentEntry::query()->withoutGlobalScopes()->where('type', 'deposit_out')->count())->toBe(1);
});

// RN-09 / Y6
test('reference is required except in cash and pre-authorisation only serves the deposit', function () {
    $ctx = rentalSetup();
    $account = contractAccount(paidContract($ctx));

    expect(fn () => pay($account, $ctx['agent'], 'payment', kz(1000), ['method' => 'card']))
        ->toThrow(ValidationException::class, 'Indique a referência do comprovativo.');
    expect(fn () => pay($account, $ctx['agent'], 'payment', kz(1000), ['method' => 'card_preauth', 'reference' => 'X']))
        ->toThrow(ValidationException::class, 'A pré-autorização de cartão só serve para a caução.');

    $entry = pay($account, $ctx['agent'], 'payment', kz(1000), ['method' => 'multicaixa_express', 'reference' => 'MCX-9']);
    expect($entry->method?->value)->toBe('multicaixa_express');
});

// T-04 / CA-06: reembolso e anulação só para gestor e financeiro, com motivo.
test('counter agents cannot refund or void; managers can with a reason', function () {
    $ctx = rentalSetup();
    $account = contractAccount(paidContract($ctx));
    $overpaid = pay($account, $ctx['agent'], 'payment', $account->balance + kz(5000));
    expect($account->refresh()->credit())->toBe(kz(5000));

    $payload = ['type' => 'refund', 'amount' => '5000,00', 'method' => 'cash', 'notes' => 'Pago a mais'];
    $this->actingAs($ctx['agent'])->post(route('payments.accounts.entries.store', $account), $payload)->assertForbidden();
    $this->actingAs($ctx['agent'])->post(route('payments.entries.void', $overpaid), ['reason' => 'Engano'])->assertForbidden();

    $manager = userWithRole(Role::BranchManager, [$ctx['branch']]);
    $this->actingAs($manager)->post(route('payments.accounts.entries.store', $account), [...$payload, 'notes' => ''])
        ->assertSessionHasErrors(['notes' => 'Indique o motivo do reembolso.']);
    $this->actingAs($manager)->post(route('payments.accounts.entries.store', $account), [...$payload, 'amount' => '5000,01'])
        ->assertSessionHasErrors('amount');
    $this->actingAs($manager)->post(route('payments.accounts.entries.store', $account), $payload)->assertSessionHasNoErrors();

    expect($account->refresh()->balance)->toBe(0)->and($account->credit())->toBe(0);
});

// T-05 / CA-07 / RN-07: anulação só no próprio dia; o movimento nunca se altera de outra forma.
test('entries are voided only on the same day and are otherwise immutable', function () {
    $ctx = rentalSetup();
    $account = contractAccount(paidContract($ctx));
    $manager = userWithRole(Role::BranchManager, [$ctx['branch']]);
    $entry = pay($account, $ctx['agent'], 'payment', kz(2000));
    $balance = $account->refresh()->balance;

    app(VoidEntry::class)->handle($entry, 'Valor errado', $manager);
    expect($entry->refresh()->status)->toBe(EntryStatus::Voided)
        ->and($account->refresh()->balance)->toBe($balance + kz(2000));
    expect(fn () => app(VoidEntry::class)->handle($entry, 'Outra vez', $manager))->toThrow(ValidationException::class, 'já foi anulado');

    $old = pay($account, $ctx['agent'], 'payment', kz(1000));
    $this->travel(1)->days();
    expect(fn () => app(VoidEntry::class)->handle($old, 'Tarde', $manager))
        ->toThrow(ValidationException::class, 'Só se anulam movimentos do próprio dia. Registe um reembolso.');

    expect(fn () => $old->fill(['amount' => 1])->save())->toThrow(LogicException::class)
        ->and(fn () => $old->delete())->toThrow(LogicException::class);
});

// Revisão de segurança: a caução do check-out não se anula; corrige-se com uma devolução.
test('the deposit received at check-out cannot be voided', function () {
    $ctx = rentalSetup();
    $account = contractAccount(paidContract($ctx));
    $depositIn = PaymentEntry::query()->withoutGlobalScopes()->where('account_id', $account->id)->where('type', 'deposit_in')->sole();

    expect(fn () => app(VoidEntry::class)->handle($depositIn, 'Engano', userWithRole(Role::BranchManager, [$ctx['branch']])))
        ->toThrow(ValidationException::class, 'A caução recebida no check-out não se anula. Registe uma devolução de caução.');
    expect($depositIn->refresh()->status)->toBe(EntryStatus::Valid);
});

// Revisão de segurança: um pagamento reembolsado só se anula depois de anular o reembolso.
test('a refunded payment cannot be voided before its refund', function () {
    $ctx = rentalSetup();
    $account = contractAccount(paidContract($ctx));
    $manager = userWithRole(Role::BranchManager, [$ctx['branch']]);
    $payment = pay($account, $ctx['agent'], 'payment', $account->balance + kz(5000));
    $refund = pay($account->refresh(), $manager, 'refund', kz(5000), ['notes' => 'Pago a mais']);

    expect(fn () => app(VoidEntry::class)->handle($payment, 'Engano', $manager))
        ->toThrow(ValidationException::class, 'Este pagamento já foi reembolsado. Anule primeiro o reembolso.');

    app(VoidEntry::class)->handle($refund, 'Engano', $manager);
    app(VoidEntry::class)->handle($payment, 'Engano', $manager);
    expect($account->refresh()->paid)->toBe(0);
});

// Revisão de segurança: segregação de funções.
test('the system administrator sees payments but does not move money', function () {
    $admin = userWithRole(Role::SystemAdministrator);

    expect($admin->hasPermissionTo('payments.entries.view'))->toBeTrue()
        ->and($admin->hasPermissionTo('payments.entries.create'))->toBeFalse()
        ->and($admin->hasPermissionTo('payments.refunds.create'))->toBeFalse()
        ->and($admin->hasPermissionTo('payments.entries.void'))->toBeFalse();
});

// T-01 / CA-08 / Y5: a penalização abate o pré-pagamento; o resto fica crédito.
test('a cancelled reservation turns the penalty into debt covered by the prepayment', function () {
    $ctx = rentalSetup();
    BranchReservationSettings::forBranch($ctx['branch']->id)->fill([
        'cancellation_fee_type' => 'fixed', 'cancellation_fee_amount' => kz(10000), 'fee_currency' => 'AOA', 'free_cancellation_hours' => 48,
    ])->save();
    $reservation = reserve($ctx, inHours(24), inHours(96));
    app(RecordReservationPayment::class)->handle($reservation->id, ['amount' => kz(30000), 'method' => 'cash', 'branch_id' => $ctx['branch']->id], $ctx['agent']);

    app(CancelReservation::class)->handle($reservation, 'Desistiu', $ctx['agent']);
    $account = PaymentAccount::query()->withoutGlobalScopes()->where('reservation_id', $reservation->id)->sole();

    expect($account->final)->toBeTrue()
        ->and($account->amount)->toBe(kz(10000))
        ->and($account->balance)->toBe(-kz(20000))
        ->and(app(CustomerBalance::class)->handle($ctx['customer']->id))->toBe([['currency' => 'AOA', 'debt' => 0, 'credit' => kz(20000)]]);

    // Sem pré-pagamento, a penalização fica em dívida e paga-se na página da reserva.
    $other = reserve($ctx, inHours(30), inHours(100));
    app(CancelReservation::class)->handle($other, 'Desistiu', $ctx['agent']);
    expect(PaymentAccount::query()->withoutGlobalScopes()->where('reservation_id', $other->id)->sole()->balance)->toBe(kz(10000));

    $this->actingAs($ctx['agent'])->post(route('payments.reservations.store', $other->id), ['amount' => '10000,00', 'method' => 'cash'])
        ->assertSessionHasNoErrors();
    expect(PaymentAccount::query()->withoutGlobalScopes()->where('reservation_id', $other->id)->sole()->balance)->toBe(0);
});

// Y4: o pré-pagamento só se regista em reservas confirmadas.
test('prepayment requires a confirmed reservation', function () {
    $ctx = rentalSetup();
    $pending = reserve($ctx, inHours(24), inHours(96), false);

    expect(fn () => app(RecordReservationPayment::class)->handle($pending->id, ['amount' => kz(100), 'method' => 'cash', 'branch_id' => $ctx['branch']->id], $ctx['agent']))
        ->toThrow(ValidationException::class, 'Confirme a reserva antes de registar o pré-pagamento.');
});

// T-06 / CA-09: aviso no check-out com o total, sem detalhes da outra delegação.
test('check-out shows the customer debt from other branches without details', function () {
    $ctx = rentalSetup();
    $elsewhere = Branch::factory()->create();
    PaymentAccount::query()->create([
        'branch_id' => $elsewhere->id, 'customer_id' => $ctx['customer']->id, 'kind' => AccountKind::Reservation,
        'reservation_id' => reserve($ctx, inHours(24), inHours(48))->id, 'number' => 'OUTRA-RS-1', 'currency' => 'AOA',
        'amount' => kz(7000), 'final' => true, 'balance' => kz(7000),
    ]);
    $reservation = reserve($ctx, inHours(50), inHours(96));
    $this->travel(50)->hours();
    $contract = openFromReservation($ctx, $reservation);

    $this->actingAs($ctx['agent'])->get(route('rentals.check-out', $contract))->assertOk()
        ->assertInertia(fn ($page) => $page->where('customerBalance', [['currency' => 'AOA', 'debt' => kz(7000), 'credit' => 0]]));
    $this->actingAs($ctx['agent'])->get(route('payments.debts'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('accounts.data', []));
});

// T-04 / CA-10: isolamento por delegação.
test('entries and accounts of another branch are not reachable', function () {
    $ctx = rentalSetup();
    $account = contractAccount(paidContract($ctx));
    $entry = PaymentEntry::query()->withoutGlobalScopes()->where('account_id', $account->id)->firstOrFail();
    $stranger = userWithRole(Role::CounterAgent, [Branch::factory()->create()]);

    $this->actingAs($stranger)->get(route('payments.accounts.show', $account))->assertNotFound();
    $this->actingAs($stranger)->post(route('payments.accounts.entries.store', $account), ['amount' => '10,00', 'method' => 'cash'])->assertNotFound();
    $this->actingAs($stranger)->get(route('payments.entries.print', $entry))->assertNotFound();
    $this->actingAs($stranger)->post(route('payments.entries.void', $entry), ['reason' => 'Teste'])->assertNotFound();
    $this->actingAs($stranger)->post(route('payments.reservations.store', $account->reservation_id), ['amount' => '10,00', 'method' => 'cash'])->assertNotFound();

    $fleet = userWithRole(Role::FleetTechnician, [$ctx['branch']]);
    $this->actingAs($fleet)->get(route('payments.index'))->assertForbidden();
    $this->actingAs($ctx['agent'])->get(route('payments.accounts.show', $account))->assertOk();
});

// T-07 / CA-11 / CA-12: comprovativo interno e totais do dia.
test('receipt is marked internal and daily totals match valid entries', function () {
    $ctx = rentalSetup();
    $account = contractAccount(paidContract($ctx, 0, ['deposit_method' => 'card', 'deposit_reference' => 'TPA-1']));
    $cash = pay($account, $ctx['agent'], 'payment', kz(5000));
    pay($account, $ctx['agent'], 'payment', kz(2000));
    pay($account, $ctx['agent'], 'deposit_out', kz(1000));
    app(VoidEntry::class)->handle($cash, 'Engano', userWithRole(Role::BranchManager, [$ctx['branch']]));

    $this->actingAs($ctx['agent'])->get(route('payments.entries.print', $cash))->assertOk()
        ->assertInertia(fn ($page) => $page->component('payments/receipt')->where('entry.number', $cash->number)->where('entry.status', 'voided'));
    expect(file_get_contents(resource_path('js/pages/payments/receipt.tsx')))->toContain('Documento interno. Não serve de recibo nem de factura.');

    $this->actingAs($ctx['agent'])->get(route('payments.index', ['branch' => $ctx['branch']->id]))->assertOk()
        ->assertInertia(fn ($page) => $page->has('entries.data', 4)->where('totals', [
            ['method' => 'Cartão (TPA)', 'currency' => 'AOA', 'received' => kz(150000), 'paid_out' => 0, 'net' => kz(150000)],
            ['method' => 'Numerário', 'currency' => 'AOA', 'received' => kz(2000), 'paid_out' => kz(1000), 'net' => kz(1000)],
        ]));
});

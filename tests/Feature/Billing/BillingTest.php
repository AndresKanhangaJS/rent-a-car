<?php

use App\Modules\Billing\Application\Actions\IssueContractInvoice;
use App\Modules\Billing\Application\Actions\IssueReceipt;
use App\Modules\Billing\Application\Actions\SaveTaxExemption;
use App\Modules\Billing\Application\Actions\VerifyChain;
use App\Modules\Billing\Domain\Enums\AgtStatus;
use App\Modules\Billing\Domain\Enums\DocumentStatus;
use App\Modules\Billing\Domain\Enums\SourceType;
use App\Modules\Billing\Domain\Models\Document;
use App\Modules\Billing\Domain\Models\PendingDocument;
use App\Modules\Billing\Domain\Models\Series;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Payments\Application\Actions\RecordEntry;
use App\Modules\Payments\Application\Actions\VoidEntry;
use App\Modules\Payments\Domain\Models\PaymentAccount;
use App\Modules\Pricing\Domain\Models\TaxRate;
use App\Modules\Reservations\Application\Actions\CancelReservation;
use App\Modules\Reservations\Domain\Models\BranchReservationSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2027, 1, 10)->setTime(8, 0));
    Notification::fake();
    // Nenhum pedido à AGT (CA-11); só o SSR do Inertia, que falha e cai para a renderização no cliente.
    Http::fake(['localhost:5173/*' => Http::response(status: 404)]);
    Http::preventStrayRequests();
});

function billingAccount(int $contractId): PaymentAccount
{
    return PaymentAccount::query()->withoutGlobalScopes()->where('contract_id', $contractId)->firstOrFail();
}

// T-01 / T-02 / CA-01 / CA-02
test('closing a contract issues the invoice with the settlement lines and a receipt for the prepayment', function () {
    $ctx = rentalSetup();
    billingSetup($ctx['branch']);
    $contract = closedContract($ctx, kz(30000));

    $invoice = contractInvoice($contract);
    expect($invoice)->not->toBeNull()
        ->and($invoice->document_no)->toBe('FT '.Series::query()->withoutGlobalScopes()->where('document_type', 'FT')->sole()->code.'/1')
        ->and($invoice->gross_total)->toBe($contract->total)
        ->and($invoice->tax_total)->toBe($contract->tax_total)
        ->and($invoice->previous_hash)->toBeNull()
        ->and($invoice->agt_status)->toBe(AgtStatus::NotApplicable)
        ->and($invoice->lines()->count())->toBe(count($contract->settlement['lines']))
        ->and($invoice->lines()->sum('gross'))->toEqual($contract->total);

    $receipt = Document::query()->withoutGlobalScopes()->where('document_type', 'RC')->sole();
    expect($receipt->gross_total)->toBe(kz(30000))
        ->and($receipt->related_document_id)->toBe($invoice->id)
        ->and(app(IssueReceipt::class)->open($invoice))->toBe($contract->total - kz(30000));
});

// T-02 / CA-03
test('a payment on an invoiced contract issues a receipt and voiding it cancels the receipt', function () {
    $ctx = rentalSetup();
    billingSetup($ctx['branch']);
    $contract = closedContract($ctx);
    $invoice = contractInvoice($contract);
    $manager = userWithRole(Role::BranchManager, [$ctx['branch']]);

    $entry = app(RecordEntry::class)->handle(billingAccount($contract->id), [
        'type' => 'payment', 'amount' => kz(5000), 'method' => 'cash', 'branch_id' => $ctx['branch']->id,
    ], $ctx['agent']);
    $receipt = Document::query()->withoutGlobalScopes()->where('document_type', 'RC')->sole();
    expect($receipt->gross_total)->toBe(kz(5000))
        ->and($receipt->tax_total + $receipt->net_total)->toBe(kz(5000))
        ->and(app(IssueReceipt::class)->open($invoice))->toBe($invoice->gross_total - kz(5000));

    app(VoidEntry::class)->handle($entry, 'Valor errado no TPA', $manager);
    expect($receipt->fresh()->status)->toBe(DocumentStatus::Cancelled)
        ->and(app(IssueReceipt::class)->open($invoice))->toBe($invoice->gross_total);
});

// T-03 / CA-04 / RF-16
test('a contract without series closes and waits in the pending list until issued', function () {
    $ctx = rentalSetup();
    billingSetup($ctx['branch'], ['RC']);
    $contract = closedContract($ctx);

    expect($contract->status->value)->toBe('closed')->and(contractInvoice($contract))->toBeNull();
    $pending = PendingDocument::query()->withoutGlobalScopes()->where('source_type', SourceType::Contract)->sole();
    expect($pending->reason)->toContain('Não existe série activa de Factura');

    $finance = userWithRole(Role::Finance);
    $this->actingAs($finance)->post(route('billing.series.store'), ['branch_id' => $ctx['branch']->id, 'document_type' => 'FT', 'year' => 2027])
        ->assertSessionHasNoErrors();
    $manager = userWithRole(Role::BranchManager, [$ctx['branch']]);
    $this->actingAs($manager)->post(route('billing.pending.issue', $pending->id))->assertSessionHasNoErrors();

    expect(contractInvoice($contract))->not->toBeNull()->and($pending->fresh()->resolved_at)->not->toBeNull();
});

test('a company without NIF is not invoiced automatically', function () {
    $ctx = rentalSetup();
    billingSetup($ctx['branch']);
    $ctx['customer']->forceFill(['type' => 'company', 'nif' => null, 'nif_normalized' => null])->saveQuietly();

    $contract = closedContract($ctx);

    expect(contractInvoice($contract))->toBeNull()
        ->and(PendingDocument::query()->withoutGlobalScopes()->sole()->reason)->toBe('O cliente empresa não tem NIF.');
});

// T-04 / CA-05 / CA-13: numeração seguida e cadeia válida; adulteração detectada.
test('documents are numbered without gaps and the signed chain detects tampering', function () {
    $ctx = rentalSetup(3);
    billingSetup($ctx['branch']);
    $ctx['vehicles'] = [$ctx['vehicles'][0]];
    closedContract($ctx);
    closedContract($ctx);
    closedContract($ctx);

    $series = Series::query()->withoutGlobalScopes()->where('document_type', 'FT')->sole();
    expect(Document::query()->withoutGlobalScopes()->where('series_id', $series->id)->orderBy('number')->pluck('number')->all())->toBe([1, 2, 3])
        ->and($series->last_number)->toBe(3)
        ->and(app(VerifyChain::class)->handle($series))->toBe(['checked' => 3, 'invalid' => null]);

    $second = Document::query()->withoutGlobalScopes()->where('series_id', $series->id)->where('number', 2)->sole();
    DB::table('billing_documents')->where('id', $second->id)->update(['gross_total' => $second->gross_total + 100, 'net_total' => $second->net_total + 100]);
    expect(app(VerifyChain::class)->handle($series)['invalid'])->toBe($second->document_no);
});

// T-05 / CA-06
test('issued documents and lines cannot be changed or deleted', function () {
    $ctx = rentalSetup();
    billingSetup($ctx['branch']);
    $invoice = contractInvoice(closedContract($ctx));
    $line = $invoice->lines()->first();

    expect(fn () => $invoice->fill(['gross_total' => 1])->save())->toThrow(LogicException::class)
        ->and(fn () => $invoice->delete())->toThrow(LogicException::class)
        ->and(fn () => $line->fill(['gross' => 1])->save())->toThrow(LogicException::class)
        ->and(fn () => $line->delete())->toThrow(LogicException::class);
});

// T-06 / T-07 / CA-07 / CA-08
test('managers issue partial credit notes up to the available value; counter agents cannot', function () {
    $ctx = rentalSetup();
    billingSetup($ctx['branch']);
    $invoice = contractInvoice(closedContract($ctx));
    $line = $invoice->lines()->first();
    $manager = userWithRole(Role::BranchManager, [$ctx['branch']]);
    $payload = ['reason' => 'Desconto comercial acordado', 'lines' => [$line->id => '1000,00']];

    $this->actingAs($ctx['agent'])->post(route('billing.documents.credit-notes.store', $invoice), $payload)->assertForbidden();
    $this->actingAs($ctx['agent'])->post(route('billing.documents.cancel', $invoice), ['reason' => 'Cliente errado no contrato'])->assertForbidden();

    $this->actingAs($manager)->post(route('billing.documents.credit-notes.store', $invoice), $payload)->assertSessionHasNoErrors();
    $note = Document::query()->withoutGlobalScopes()->where('document_type', 'NC')->sole();
    expect($note->related_document_id)->toBe($invoice->id)->and($note->gross_total)->toBe(kz(1000))
        ->and($note->lines()->sole()->origin_line_id)->toBe($line->id)
        ->and(app(IssueReceipt::class)->open($invoice))->toBe($invoice->gross_total - kz(1000));

    $excess = number_format(($line->gross - kz(1000) + 1) / 100, 2, ',', '');
    $this->actingAs($manager)->post(route('billing.documents.credit-notes.store', $invoice), [...$payload, 'lines' => [$line->id => $excess]])
        ->assertSessionHasErrors("lines.{$line->id}");
});

test('an invoice without receipts can be cancelled and issued again; with receipts it cannot', function () {
    $ctx = rentalSetup();
    billingSetup($ctx['branch']);
    $contract = closedContract($ctx);
    $invoice = contractInvoice($contract);
    $manager = userWithRole(Role::BranchManager, [$ctx['branch']]);

    $this->actingAs($manager)->post(route('billing.documents.cancel', $invoice), ['reason' => 'Cliente errado no contrato'])->assertSessionHasNoErrors();
    expect($invoice->fresh()->status)->toBe(DocumentStatus::Cancelled);
    $pending = PendingDocument::query()->withoutGlobalScopes()->where('source_id', $contract->id)->sole();
    expect($pending->reason)->toContain('anulada');

    $this->actingAs($manager)->post(route('billing.pending.issue', $pending->id))->assertSessionHasNoErrors();
    $again = contractInvoice($contract);
    expect($again->id)->not->toBe($invoice->id)->and($again->number)->toBe(2);

    app(RecordEntry::class)->handle(billingAccount($contract->id), ['type' => 'payment', 'amount' => kz(100), 'method' => 'cash', 'branch_id' => $ctx['branch']->id], $ctx['agent']);
    $this->actingAs($manager)->post(route('billing.documents.cancel', $again), ['reason' => 'Cliente errado no contrato'])
        ->assertSessionHasErrors(['document' => 'A factura tem recibos ou notas de crédito válidos. Emita uma nota de crédito.']);
});

// T-09 / CA-11
test('homologation documents print with the test notice and QR code and nothing is sent to the AGT', function () {
    $ctx = rentalSetup();
    billingSetup($ctx['branch']);
    $invoice = contractInvoice(closedContract($ctx));

    $this->actingAs($ctx['agent'])->get(route('billing.documents.print', $invoice))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('billing/print')
            ->where('document.test', true)->where('copy', false)->where('qr', fn ($svg) => str_contains((string) $svg, '<svg')));
    $this->actingAs($ctx['agent'])->get(route('billing.documents.print', $invoice))->assertInertia(fn (AssertableInertia $page) => $page->where('copy', true));
    expect($invoice->fresh()->printed_at)->not->toBeNull();
    // Http::preventStrayRequests: qualquer pedido HTTP teria falhado o teste.
});

test('production without the AGT flag issues nothing', function () {
    $ctx = rentalSetup();
    billingSetup($ctx['branch']);
    config(['billing.environment' => 'production']);
    $contract = closedContract($ctx);

    expect(contractInvoice($contract))->toBeNull()
        ->and(PendingDocument::query()->withoutGlobalScopes()->sole()->reason)->toContain('desligada até à certificação');
});

// T-10 / CA-12
test('documents of another branch are not reachable', function () {
    $ctx = rentalSetup();
    billingSetup($ctx['branch']);
    $invoice = contractInvoice(closedContract($ctx));
    $other = rentalSetup();

    $this->actingAs($other['agent'])->get(route('billing.documents.show', $invoice))->assertNotFound();
    $this->actingAs($ctx['agent'])->get(route('billing.documents.show', $invoice))->assertOk();
});

// T-12 / CA-14 / CA-15
test('the invoice keeps the tax in force at pick-up and zero rate lines need an exemption reason', function () {
    $ctx = rentalSetup();
    billingSetup($ctx['branch']);
    // Levantamento a 11/01 e fecho a 14/01; a taxa muda a 12/01: a factura usa a do levantamento.
    taxIva();
    TaxRate::query()->where('code', 'IVA')->update(['valid_to' => '2027-01-11']);
    TaxRate::query()->create(['code' => 'IVA', 'name' => 'IVA novo', 'rate_bp' => 1600, 'valid_from' => '2027-01-12']);
    $contract = closedContract($ctx);
    expect(contractInvoice($contract)->lines()->pluck('tax_rate_bp')->unique()->values()->all())->toBe([1400]);

    TaxRate::query()->where('code', 'IVA')->delete();
    TaxRate::query()->create(['code' => 'IVA', 'name' => 'Isento', 'rate_bp' => 0, 'valid_from' => '2020-01-01']);
    $exempt = closedContract($ctx);
    expect(contractInvoice($exempt))->toBeNull()
        ->and(PendingDocument::query()->withoutGlobalScopes()->where('source_id', $exempt->id)->sole()->reason)->toBe('Falta o motivo de isenção do imposto IVA.');

    app(SaveTaxExemption::class)->handle(null, ['code' => 'M99', 'tax_code' => 'IVA', 'description' => 'Isenção de teste', 'legal_basis' => 'Artigo de teste', 'valid_from' => '2020-01-01']);
    app(IssueContractInvoice::class)->issue($exempt->id, $exempt->branch_id, null);
    $line = contractInvoice($exempt)->lines()->first();
    expect($line->tax_rate_bp)->toBe(0)->and($line->exemption_code)->toBe('M99')->and($line->tax_amount)->toBe(0);
});

// RF-04 / F17
test('reservation penalties wait for the tax decision', function () {
    $ctx = rentalSetup();
    billingSetup($ctx['branch']);
    BranchReservationSettings::forBranch($ctx['branch']->id)->fill([
        'cancellation_fee_type' => 'fixed', 'cancellation_fee_amount' => kz(10000), 'fee_currency' => 'AOA', 'free_cancellation_hours' => 48,
    ])->save();
    $reservation = reserve($ctx, inHours(24), inHours(96));
    app(CancelReservation::class)->handle($reservation, 'Desistiu', $ctx['agent']);

    expect(PendingDocument::query()->withoutGlobalScopes()->where('source_type', SourceType::Penalty)->sole()->reason)
        ->toContain('imposto das penalizações');
});

test('the system administrator sees documents but does not issue or correct them', function () {
    $ctx = rentalSetup();
    billingSetup($ctx['branch']);
    $invoice = contractInvoice(closedContract($ctx));
    $admin = admin();

    $this->actingAs($admin)->get(route('billing.documents.show', $invoice))->assertOk();
    $this->actingAs($admin)->post(route('billing.documents.cancel', $invoice), ['reason' => 'Cliente errado no contrato'])->assertForbidden();
    $this->actingAs($admin)->get(route('billing.settings'))->assertForbidden();
});

test('using the deposit to cover the balance issues a receipt', function () {
    $ctx = rentalSetup();
    billingSetup($ctx['branch']);
    $contract = closedContract($ctx);
    $invoice = contractInvoice($contract);
    $account = billingAccount($contract->id);

    app(RecordEntry::class)->handle($account, ['type' => 'deposit_applied', 'amount' => min($account->deposit_held, $account->balance), 'branch_id' => $ctx['branch']->id], $ctx['agent']);
    $receipts = Document::query()->withoutGlobalScopes()->where('document_type', 'RC')->get();
    expect($receipts)->toHaveCount(1)->and($receipts[0]->gross_total)->toBe(min($account->deposit_held, $account->balance))
        ->and($receipts[0]->related_document_id)->toBe($invoice->id);
});

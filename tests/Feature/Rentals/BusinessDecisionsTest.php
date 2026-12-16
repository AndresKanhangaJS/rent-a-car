<?php

use App\Modules\Audit\Domain\Models\AuditEntry;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Pricing\Domain\Models\BranchPricingSettings;
use App\Modules\Pricing\Domain\Models\Currency;
use App\Modules\Rentals\Application\Actions\CheckInRental;
use App\Modules\Rentals\Application\Actions\CloseRental;
use App\Modules\Rentals\Domain\Enums\ChecklistStatus;
use App\Modules\Rentals\Domain\Enums\ContractStatus;
use App\Modules\Rentals\Domain\Models\BranchFuelRate;
use App\Modules\Rentals\Domain\Models\RentalChecklistItem;
use App\Modules\Rentals\Domain\Models\RentalChecklistMark;
use App\Modules\Rentals\Domain\Models\RentalContract;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2027, 1, 10)->setTime(8, 0));
    Notification::fake();
});

/** Reserva de 3 dias daqui a 24 h, entregue no levantamento e devolvida 72 h depois (ainda por registar). */
function dueForReturn(array $ctx, int $vehicle = 0): RentalContract
{
    $reservation = reserve($ctx, inHours(24), inHours(96));
    test()->travel(24)->hours();
    $contract = checkOutContract($ctx, openFromReservation($ctx, $reservation), $ctx['vehicles'][$vehicle]);
    test()->travel(72)->hours();

    return $contract;
}

// T-14 / CA-16 / C25
test('backdating the return beyond the grace period needs a manager and a reason', function () {
    $ctx = rentalSetup(2);
    BranchPricingSettings::query()->create(['branch_id' => $ctx['branch']->id, 'grace_minutes' => 30]);
    $manager = userWithRole(Role::BranchManager, [$ctx['branch']]);
    $contract = dueForReturn($ctx);

    $twoHoursAgo = CarbonImmutable::now()->subHours(2);
    expect(fn () => checkInContract($ctx, $contract, 100, ['returned_at' => $twoHoursAgo]))
        ->toThrow(ValidationException::class, 'Só o gestor');
    expect(fn () => checkInContract($ctx, $contract, 100, ['returned_at' => $twoHoursAgo], $manager))
        ->toThrow(ValidationException::class, 'Indique o motivo');

    $returned = checkInContract($ctx, $contract, 100, ['returned_at' => $twoHoursAgo, 'return_time_reason' => 'Cliente entregou às 14h, havia fila'], $manager);
    expect($returned->checked_in_at->equalTo($twoHoursAgo->startOfSecond()))->toBeTrue()
        ->and($returned->return_time_reason)->toBe('Cliente entregou às 14h, havia fila');

    $entry = AuditEntry::query()->where('subject_id', $returned->id)->where('event', 'checked-in')->firstOrFail();
    expect($entry->properties['return_time_reason'])->toBe('Cliente entregou às 14h, havia fila')
        ->and($entry->properties)->toHaveKeys(['returned_at', 'recorded_at']);
});

test('the counter can backdate the return within the grace period', function () {
    $ctx = rentalSetup(1);
    BranchPricingSettings::query()->create(['branch_id' => $ctx['branch']->id, 'grace_minutes' => 30]);
    $contract = dueForReturn($ctx);

    $returned = checkInContract($ctx, $contract, 100, ['returned_at' => CarbonImmutable::now()->subMinutes(20)]);

    expect($returned->status)->toBe(ContractStatus::Returned)
        ->and($returned->return_time_reason)->toBeNull();
});

// T-15 / CA-17 / C27
test('missing items charge the reference and amounts above it wait for the manager', function () {
    $ctx = rentalSetup(1);
    $manager = userWithRole(Role::BranchManager, [$ctx['branch']]);
    [$jack, $triangle, $vest] = RentalChecklistItem::query()->active()->get()->take(3)->all();
    $jack->update(['reference_amount' => kz(5000), 'currency' => 'AOA']);
    $triangle->update(['reference_amount' => kz(5000), 'currency' => 'AOA']);
    $contract = dueForReturn($ctx);

    $returned = checkInContract($ctx, $contract, 100, ['checklist' => [
        $jack->id => ['present' => false, 'amount' => null],    // referência
        $triangle->id => ['present' => false, 'amount' => kz(8000)], // acima da referência
        $vest->id => ['present' => false, 'amount' => kz(1000)],     // sem referência
    ]]);

    $marks = RentalChecklistMark::query()->where('contract_id', $returned->id)->where('stage', 'in')->get()->keyBy('item_id');
    expect($marks[$jack->id]->status)->toBe(ChecklistStatus::Accepted)
        ->and($marks[$jack->id]->amount)->toBe(kz(5000))
        ->and($marks[$triangle->id]->status)->toBe(ChecklistStatus::Pending)
        ->and($marks[$vest->id]->status)->toBe(ChecklistStatus::Pending)
        ->and(array_column(settlementLines($returned, 'checklist'), 'gross'))->toBe([kz(5000)]);

    expect(fn () => app(CloseRental::class)->handle($returned, [], $ctx['agent'], true))->toThrow(ValidationException::class, 'itens em falta por avaliar');
    expect(fn () => app(CloseRental::class)->handle($returned, ['checklist' => [$triangle->id => kz(7000)]], $ctx['agent'], false))
        ->toThrow(ValidationException::class, 'Só o gestor');

    $closed = app(CloseRental::class)->handle($returned, ['checklist' => [$triangle->id => kz(7000), $vest->id => kz(1000)]], $manager, true)[0];

    expect($closed->status)->toBe(ContractStatus::Closed)
        ->and(array_column(settlementLines($closed, 'checklist'), 'gross'))->toBe([kz(5000), kz(7000), kz(1000)]);
});

// T-16 / CA-18 / C28
test('fuel rates in another currency are not charged and keep their own currency', function () {
    $ctx = rentalSetup(1);
    $manager = userWithRole(Role::BranchManager, [$ctx['branch']]);
    Currency::query()->forceCreate(['code' => 'USD', 'name' => 'Dólar', 'symbol' => 'US$', 'decimals' => 2, 'is_active' => true]);

    $this->actingAs($manager)->put(route('rentals.settings.update'), [
        'branch_id' => $ctx['branch']->id, 'default_return_status_id' => '', 'fuel_currency' => 'USD',
        'fuel_rates' => [$ctx['category']->id => '10,00'],
    ])->assertSessionHasNoErrors();
    expect(BranchFuelRate::query()->withoutGlobalScopes()->value('currency'))->toBe('USD');

    $contract = dueForReturn($ctx);
    [$returned, $warnings] = app(CheckInRental::class)->handle($contract, [
        'returned_at' => null, 'actual_return_branch_id' => $contract->return_branch_id, 'in_km' => $contract->fresh()->out_km + 100,
        'in_fuel' => 2, 'vehicle_status_id' => availableStatusId(), 'status_reason' => null,
    ], $ctx['agent']);

    expect(settlementLines($returned, 'fuel'))->toBe([])
        ->and($warnings)->toContain('Combustível em falta sem valor configurado para esta categoria e moeda: não foi cobrado.');
});

test('the head office sets reference amounts for checklist items', function () {
    $item = RentalChecklistItem::query()->active()->firstOrFail();
    $admin = admin();

    $this->actingAs($admin)->put(route('rentals.catalog.update'), [
        'terms_text' => '', 'items' => [['id' => (string) $item->id, 'name' => $item->name, 'is_active' => true, 'reference_amount' => '5.000,00', 'currency' => 'AOA']],
    ])->assertSessionHasNoErrors();

    expect($item->fresh()->reference_amount)->toBe(kz(5000))->and($item->fresh()->currency)->toBe('AOA');

    $this->actingAs($admin)->put(route('rentals.catalog.update'), [
        'terms_text' => '', 'items' => [['id' => (string) $item->id, 'name' => $item->name, 'is_active' => true, 'reference_amount' => '', 'currency' => 'AOA']],
    ])->assertSessionHasNoErrors();

    expect($item->fresh()->reference_amount)->toBeNull()->and($item->fresh()->currency)->toBeNull();
});

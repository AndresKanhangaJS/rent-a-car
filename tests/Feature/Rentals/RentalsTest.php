<?php

use App\Modules\Fleet\Domain\Enums\SystemStatus;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleStatus;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Pricing\Domain\Models\BranchPricingSettings;
use App\Modules\Rentals\Application\Actions\CancelRental;
use App\Modules\Rentals\Application\Actions\CloseRental;
use App\Modules\Rentals\Application\Actions\ExtendRental;
use App\Modules\Rentals\Application\Actions\SwapRentalVehicle;
use App\Modules\Rentals\Domain\Enums\ContractStatus;
use App\Modules\Rentals\Domain\Enums\DamageStatus;
use App\Modules\Rentals\Domain\Models\BranchFuelRate;
use App\Modules\Rentals\Domain\Models\BranchRentalSettings;
use App\Modules\Rentals\Domain\Models\RentalContract;
use App\Modules\Rentals\Domain\Models\RentalDamage;
use App\Modules\Rentals\Domain\Models\RentalExtension;
use App\Modules\Reservations\Domain\Enums\ReservationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2027, 1, 10)->setTime(8, 0));
    Notification::fake();
});

/** Reserva de 3 dias daqui a 24 h, depois avança até ao levantamento e entrega a viatura. */
function activeFromReservation(array $ctx, int $vehicle = 0): RentalContract
{
    $reservation = reserve($ctx, inHours(24), inHours(96));
    test()->travel(24)->hours();
    $contract = openFromReservation($ctx, $reservation);

    return checkOutContract($ctx, $contract, $ctx['vehicles'][$vehicle]);
}

// T-01 / CA-01 / CA-11
test('a confirmed reservation becomes an active contract and is returned in another branch', function () {
    $ctx = rentalSetup();
    $vehicle = $ctx['vehicles'][0];
    $reservation = reserve($ctx, inHours(24), inHours(96));
    $this->travel(24)->hours();

    $contract = openFromReservation($ctx, $reservation);
    expect($contract->status)->toBe(ContractStatus::Open)
        ->and($contract->number)->toMatch('/^[A-Z0-9-]+-CT-2027-000001$/');

    $active = checkOutContract($ctx, $contract, $vehicle);
    expect($active->status)->toBe(ContractStatus::Active)
        ->and($vehicle->fresh()->status->code)->toBe(SystemStatus::Rented->value)
        ->and($reservation->fresh()->status)->toBe(ReservationStatus::Converted)
        ->and($active->out_km)->toBe($vehicle->odometer_km);

    $other = Branch::factory()->create();
    $ctx['agent']->branches()->attach($other->id);
    $preparation = VehicleStatus::query()->where('code', 'preparation')->firstOrFail();
    $this->travel(72)->hours();
    $returned = checkInContract($ctx, $active, 300, ['actual_return_branch_id' => $other->id, 'vehicle_status_id' => $preparation->id]);

    expect($returned->status)->toBe(ContractStatus::Returned)
        ->and($returned->total)->toBe($returned->settlement['total'])
        ->and($vehicle->fresh()->branch_id)->toBe($other->id)
        ->and($vehicle->fresh()->status_id)->toBe($preparation->id)
        ->and($vehicle->fresh()->odometer_km)->toBe($active->out_km + 300);

    $closed = app(CloseRental::class)->handle($returned, [], $ctx['agent'], true)[0];
    expect($closed->status)->toBe(ContractStatus::Closed)->and($closed->closed_at)->not->toBeNull();
});

// T-02 / CA-02
test('only confirmed reservations without an open contract can be converted', function () {
    $ctx = rentalSetup(2);
    $pending = reserve($ctx, inHours(24), inHours(48), confirm: false);
    expect(fn () => openFromReservation($ctx, $pending))->toThrow(ValidationException::class, 'não pode dar origem');

    $confirmed = reserve($ctx, inHours(24), inHours(48));
    openFromReservation($ctx, $confirmed);
    expect(fn () => openFromReservation($ctx, $confirmed))->toThrow(ValidationException::class, 'já tem o contrato');
});

// T-03 / CA-03
test('check-out refuses drivers with an expired licence', function () {
    $ctx = rentalSetup();
    $ctx['driver']->forceFill(['licence_expires_on' => now()->subDay()->toDateString()])->save();
    $reservation = reserve($ctx, inHours(24), inHours(48));
    $this->travel(24)->hours();
    $contract = openFromReservation($ctx, $reservation);

    expect(fn () => checkOutContract($ctx, $contract, $ctx['vehicles'][0]))
        ->toThrow(ValidationException::class, 'Não é possível entregar a viatura');
    expect($ctx['vehicles'][0]->fresh()->status->code)->toBe(SystemStatus::Available->value);
});

// T-04 / CA-04
test('a vehicle assigned to another reservation in the period is refused', function () {
    $ctx = rentalSetup(2);
    [$a, $b] = $ctx['vehicles'];
    reserve($ctx, inHours(30), inHours(60), overrides: ['vehicle_id' => $a->id]);
    $contract = openWalkIn($ctx, $b, inHours(48));

    expect(fn () => checkOutContract($ctx, $contract, $a))->toThrow(ValidationException::class);
    expect(checkOutContract($ctx, $contract, $b)->status)->toBe(ContractStatus::Active);
});

// T-05 / CA-05
test('a walk-in is refused when the category is fully reserved', function () {
    $ctx = rentalSetup(1);
    reserve($ctx, inHours(8), inHours(30));
    $contract = openWalkIn($ctx, $ctx['vehicles'][0], inHours(12));

    expect(fn () => checkOutContract($ctx, $contract, $ctx['vehicles'][0]))
        ->toThrow(ValidationException::class, 'Não há viaturas disponíveis');

    // Antes da reserva há lugar.
    $short = openWalkIn($ctx, $ctx['vehicles'][0], inHours(2));
    expect(checkOutContract($ctx, $short, $ctx['vehicles'][0])->status)->toBe(ContractStatus::Active)
        ->and($short->fresh()->quote['total'])->toBeGreaterThan(0);
});

// T-06 / CA-06
test('the same vehicle cannot be checked out twice', function () {
    $ctx = rentalSetup(2);
    $vehicle = $ctx['vehicles'][0];
    $first = openWalkIn($ctx, $vehicle, inHours(5));
    $second = openWalkIn($ctx, $vehicle, inHours(5));
    checkOutContract($ctx, $first, $vehicle);

    expect(fn () => checkOutContract($ctx, $second, $vehicle))->toThrow(ValidationException::class);
    expect($second->fresh()->status)->toBe(ContractStatus::Open);
});

// T-07 / CA-07
test('extra kilometres are charged at the snapshot price', function () {
    $ctx = rentalSetup();
    $contract = activeFromReservation($ctx);
    $this->travel(72)->hours();
    $returned = checkInContract($ctx, $contract, 800);

    $km = settlementLines($returned, 'km');
    expect($km)->toHaveCount(1)
        ->and($km[0]['quantity'])->toBe(200)
        ->and($km[0]['gross'])->toBe(kz(200 * 150))
        ->and($returned->settlement['km'])->toBe(['driven' => 800, 'included' => 600, 'excess' => 200]);
});

// T-07 / CA-08
test('missing fuel is charged per quarter at the category rate', function () {
    $ctx = rentalSetup();
    BranchRentalSettings::query()->create(['branch_id' => $ctx['branch']->id, 'fuel_currency' => 'AOA']);
    BranchFuelRate::query()->create(['branch_id' => $ctx['branch']->id, 'category_id' => $ctx['category']->id, 'quarter_amount' => kz(7500), 'currency' => 'AOA']);
    $contract = activeFromReservation($ctx);
    $this->travel(72)->hours();
    $returned = checkInContract($ctx, $contract, 100, ['in_fuel' => 2]);

    $fuel = settlementLines($returned, 'fuel');
    expect($fuel)->toHaveCount(1)->and($fuel[0]['gross'])->toBe(kz(15000));
});

// T-07 / CA-09
test('lateness within the grace period is free and beyond it is charged by the hour', function () {
    $ctx = rentalSetup(2);
    BranchPricingSettings::query()->create(['branch_id' => $ctx['branch']->id, 'grace_minutes' => 59]);

    $onTime = activeFromReservation($ctx, 0);
    $this->travel(72 * 60 + 50)->minutes();
    expect(settlementLines(checkInContract($ctx, $onTime, 100), 'late'))->toBe([]);

    $ctx2 = [...$ctx, 'vehicles' => [$ctx['vehicles'][1]]];
    $late = activeFromReservation($ctx2);
    $this->travel(75)->hours();
    $lines = settlementLines(checkInContract($ctx2, $late, 100), 'late');
    expect($lines)->toHaveCount(1)
        ->and($lines[0]['quantity'])->toBe(3)
        ->and($lines[0]['gross'])->toBe(kz(9000));
});

// T-08 / CA-10
test('pending damages block the close until a manager assesses them', function () {
    $ctx = rentalSetup();
    $contract = activeFromReservation($ctx);
    $this->travel(72)->hours();
    $returned = checkInContract($ctx, $contract, 100, ['damages' => [['zone' => 'front', 'type' => 'dent', 'severity' => 'medium', 'description' => null]]]);
    $damage = RentalDamage::query()->withoutGlobalScopes()->where('contract_id', $returned->id)->sole();
    expect($damage->status)->toBe(DamageStatus::Pending);

    expect(fn () => app(CloseRental::class)->handle($returned, [], $ctx['agent'], true))
        ->toThrow(ValidationException::class, 'Há danos por avaliar');
    expect(fn () => app(CloseRental::class)->handle($returned, ['damages' => [$damage->id => kz(50000)]], $ctx['agent'], true))
        ->toThrow(ValidationException::class, 'Só o gestor');

    $manager = userWithRole(Role::BranchManager, [$ctx['branch']]);
    $before = $returned->fresh()->total;
    $closed = app(CloseRental::class)->handle($returned, ['damages' => [$damage->id => kz(50000)]], $manager, true)[0];

    expect($closed->status)->toBe(ContractStatus::Closed)
        ->and($closed->total)->toBe($before + kz(50000))
        ->and($damage->fresh()->status)->toBe(DamageStatus::Assessed);
});

test('counter adjustments are limited to the role discount', function () {
    $ctx = rentalSetup();
    $contract = activeFromReservation($ctx);
    $this->travel(72)->hours();
    $returned = checkInContract($ctx, $contract, 100);

    expect(fn () => app(CloseRental::class)->handle($returned, ['adjustments' => [['kind' => 'commercial', 'amount' => $returned->total, 'reason' => 'Cliente frequente']]], $ctx['agent'], false))
        ->toThrow(ValidationException::class, 'O ajuste máximo');

    $manager = userWithRole(Role::BranchManager, [$ctx['branch']]);
    $saved = app(CloseRental::class)->handle($returned, ['adjustments' => [['kind' => 'commercial', 'amount' => kz(1000), 'reason' => 'Cortesia']]], $manager, false)[0];
    expect($saved->status)->toBe(ContractStatus::Returned)->and($saved->total)->toBe($returned->total - kz(1000));
});

// T-09 / CA-12
test('an extension re-prices the contract and is refused on conflict', function () {
    $ctx = rentalSetup();
    $contract = activeFromReservation($ctx);
    $previous = $contract->quote['total'];

    $extended = app(ExtendRental::class)->handle($contract, $contract->expected_return_at->addDay()->toImmutable(), $ctx['agent']);
    expect($extended->expected_return_at->equalTo($contract->expected_return_at->addDay()))->toBeTrue()
        ->and($extended->quote['total'])->toBeGreaterThan($previous)
        ->and(RentalExtension::query()->where('contract_id', $contract->id)->count())->toBe(1);

    reserve($ctx, inHours(24 * 5), inHours(24 * 6));
    expect(fn () => app(ExtendRental::class)->handle($extended, $extended->expected_return_at->addDays(3)->toImmutable(), $ctx['agent']))
        ->toThrow(ValidationException::class);
});

// T-10 / CA-13
test('contracts of other branches are not visible', function () {
    $ctx = rentalSetup();
    $contract = activeFromReservation($ctx);
    $outsider = userWithRole(Role::CounterAgent, [Branch::factory()->create()]);

    $this->actingAs($outsider)->get(route('rentals.show', $contract))->assertNotFound();
    $this->actingAs($ctx['agent'])->get(route('rentals.show', $contract))->assertOk();
    $this->actingAs($ctx['agent'])->get(route('rentals.index'))->assertOk();
});

test('the return branch sees the contract and can check it in', function () {
    $ctx = rentalSetup();
    $other = Branch::factory()->create();
    $reservation = reserve($ctx, inHours(24), inHours(96), overrides: ['return_branch_id' => $other->id]);
    $this->travel(24)->hours();
    $contract = checkOutContract($ctx, openFromReservation($ctx, $reservation), $ctx['vehicles'][0]);
    $remote = userWithRole(Role::CounterAgent, [$other]);

    $this->actingAs($remote)->get(route('rentals.show', $contract))->assertOk();
    $this->actingAs($remote)->get(route('rentals.check-in', $contract))->assertOk();
    $this->actingAs($remote)->post(route('rentals.extend', $contract), ['expected_return_at' => inHours(200)])->assertForbidden();
});

test('the reservations central only views contracts', function () {
    $ctx = rentalSetup();
    $central = userWithRole(Role::ReservationsAgent, [$ctx['branch']]);

    $this->actingAs($central)->get(route('rentals.index'))->assertOk();
    $this->actingAs($central)->post(route('rentals.store'), [])->assertForbidden();
});

// T-11 / CA-14
test('closed and cancelled contracts are immutable', function () {
    $ctx = rentalSetup(2);
    $contract = activeFromReservation($ctx);
    $this->travel(72)->hours();
    $closed = app(CloseRental::class)->handle(checkInContract($ctx, $contract, 10), [], $ctx['agent'], true)[0];

    expect(fn () => app(CloseRental::class)->handle($closed, [], $ctx['agent'], true))->toThrow(ValidationException::class, 'Não é possível');
    expect(fn () => app(ExtendRental::class)->handle($closed, CarbonImmutable::now()->addDays(2), $ctx['agent']))->toThrow(ValidationException::class);

    $open = openWalkIn($ctx, $ctx['vehicles'][1], inHours(5));
    $cancelled = app(CancelRental::class)->handle($open, 'Desistiu', $ctx['agent']);
    expect($cancelled->status)->toBe(ContractStatus::Cancelled);
    expect(fn () => checkOutContract($ctx, $cancelled, $ctx['vehicles'][1]))->toThrow(ValidationException::class);
});

// T-12 / CA-15
test('a late contract keeps its vehicle occupied for reservations', function () {
    $ctx = rentalSetup(1);
    $contract = activeFromReservation($ctx);
    $this->travel(80)->hours();
    expect($contract->fresh()->isLate())->toBeTrue();

    expect(fn () => reserve($ctx, inHours(24), inHours(48)))->toThrow(ValidationException::class, 'Não há viaturas disponíveis');

    checkInContract($ctx, $contract, 10);
    expect(reserve($ctx, inHours(24), inHours(48))->status)->toBe(ReservationStatus::Confirmed);
});

// T-13 / C6 / C7
test('an upgrade needs a reason and a swap moves the contract to the new vehicle', function () {
    $ctx = rentalSetup(1);
    $other = Vehicle::factory()->create(['branch_id' => $ctx['branch']->id]);
    $reservation = reserve($ctx, inHours(24), inHours(96));
    $this->travel(24)->hours();
    $contract = openFromReservation($ctx, $reservation);

    expect(fn () => checkOutContract($ctx, $contract, $other))->toThrow(ValidationException::class, 'indique o motivo');
    $active = checkOutContract($ctx, $contract, $other, ['upgrade_reason' => 'Sem viaturas da categoria']);
    expect($active->upgrade_reason)->toBe('Sem viaturas da categoria')->and($active->vehicle_id)->toBe($other->id);

    $manager = userWithRole(Role::BranchManager, [$ctx['branch']]);
    $swapped = app(SwapRentalVehicle::class)->handle($active, [
        'vehicle_id' => $ctx['vehicles'][0]->id, 'from_km' => $active->out_km + 120, 'from_fuel' => 3,
        'from_status_id' => availableStatusId(), 'status_reason' => null,
        'to_km' => $ctx['vehicles'][0]->odometer_km, 'to_fuel' => 4, 'reason' => 'Avaria',
    ], $manager);

    expect($swapped->vehicle_id)->toBe($ctx['vehicles'][0]->id)
        ->and($swapped->previous_legs_km)->toBe(120)
        ->and($other->fresh()->status->code)->toBe(SystemStatus::Available->value)
        ->and($ctx['vehicles'][0]->fresh()->status->code)->toBe(SystemStatus::Rented->value);

    $this->travel(72)->hours();
    expect(checkInContract($ctx, $swapped, 80)->kmDriven())->toBe(200);
});

test('the full flow works over HTTP', function () {
    $ctx = rentalSetup();
    $vehicle = $ctx['vehicles'][0];
    $reservation = reserve($ctx, inHours(24), inHours(96));
    $this->travel(24)->hours();
    $agent = $ctx['agent'];

    $this->actingAs($agent)->post(route('rentals.from-reservation', $reservation->id))->assertRedirect();
    $contract = RentalContract::query()->withoutGlobalScopes()->sole();
    $this->actingAs($agent)->get(route('rentals.check-out', $contract))->assertOk();
    $this->actingAs($agent)->post(route('rentals.check-out.store', $contract), [
        'vehicle_id' => $vehicle->id, 'driver_id' => $ctx['driver']->id, 'out_km' => $vehicle->odometer_km, 'out_fuel' => 4,
        'deposit_method' => 'card', 'deposit_reference' => 'TPA-1', 'damages' => [['zone' => 'rear', 'type' => 'scratch', 'severity' => 'minor']],
    ])->assertRedirect(route('rentals.show', $contract))->assertSessionHasNoErrors();

    $this->actingAs($agent)->get(route('rentals.show', $contract))->assertOk();
    $this->actingAs($agent)->get(route('rentals.print', $contract))->assertOk();
    $this->travel(72)->hours();
    $payload = ['actual_return_branch_id' => $ctx['branch']->id, 'in_km' => $vehicle->odometer_km + 700, 'in_fuel' => 4, 'vehicle_status_id' => availableStatusId()];
    $this->actingAs($agent)->postJson(route('rentals.check-in.preview', $contract), $payload)
        ->assertOk()->assertJsonPath('settlement.km.excess', 100);
    $this->actingAs($agent)->post(route('rentals.check-in.store', $contract), $payload)->assertSessionHasNoErrors();
    $this->actingAs($agent)->post(route('rentals.close', $contract), ['close' => true])->assertSessionHasNoErrors();

    expect($contract->fresh()->status)->toBe(ContractStatus::Closed);
});

test('settings are saved per branch', function () {
    $ctx = rentalSetup();
    $manager = userWithRole(Role::BranchManager, [$ctx['branch']]);

    $this->actingAs($manager)->get(route('rentals.settings.edit', ['branch' => $ctx['branch']->id]))->assertOk();
    $this->actingAs($manager)->put(route('rentals.settings.update'), [
        'branch_id' => $ctx['branch']->id, 'default_return_status_id' => '', 'fuel_currency' => 'AOA',
        'fuel_rates' => [$ctx['category']->id => '7500,00'],
    ])->assertSessionHasNoErrors();

    expect(BranchFuelRate::query()->withoutGlobalScopes()->where('branch_id', $ctx['branch']->id)->value('quarter_amount'))->toBe(kz(7500));
    $this->actingAs($ctx['agent'])->put(route('rentals.settings.update'), ['branch_id' => $ctx['branch']->id, 'fuel_currency' => 'AOA'])->assertForbidden();
});

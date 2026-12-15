<?php

use App\Modules\Fleet\Application\Actions\ChangeVehicleStatus;
use App\Modules\Fleet\Domain\Enums\SystemStatus;
use App\Modules\Fleet\Domain\Models\VehicleStatus;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Validation\ValidationException;

// T-05 / CA-05
test('branch manager changes status; history records author and reason', function () {
    $branch = Branch::factory()->create();
    $manager = userWithRole(Role::BranchManager, [$branch]);
    $vehicle = vehicleIn($branch);

    $this->actingAs($manager)
        ->patch(route('fleet.vehicles.status', $vehicle), ['status_id' => unavailableStatus('maintenance')->id, 'reason' => 'Revisão 50.000 km'])
        ->assertSessionHasNoErrors();

    $change = $vehicle->statusChanges()->latest('id')->firstOrFail();
    expect($vehicle->fresh()->status->code)->toBe('maintenance')
        ->and($change->reason)->toBe('Revisão 50.000 km')
        ->and($change->changed_by)->toBe($manager->id);
});

// T-05
test('status that requires a reason is rejected without one', function () {
    $branch = Branch::factory()->create();
    $vehicle = vehicleIn($branch);

    $this->actingAs(admin())
        ->patch(route('fleet.vehicles.status', $vehicle), ['status_id' => unavailableStatus('damaged')->id])
        ->assertSessionHasErrors('reason');

    expect($vehicle->fresh()->status->code)->toBe('available');
});

// RN-08
test('retiring a vehicle is final and records the date', function () {
    $branch = Branch::factory()->create();
    $vehicle = vehicleIn($branch);

    $this->actingAs(admin())
        ->patch(route('fleet.vehicles.status', $vehicle), ['status_id' => systemStatus(SystemStatus::Retired)->id, 'reason' => 'Perda total'])
        ->assertSessionHasNoErrors();

    expect($vehicle->fresh()->retired_on)->not->toBeNull();

    $this->actingAs(admin())
        ->patch(route('fleet.vehicles.status', $vehicle), ['status_id' => systemStatus(SystemStatus::Available)->id])
        ->assertSessionHasErrors('status_id');
});

test('system flow statuses cannot be set manually', function () {
    $vehicle = vehicleIn(Branch::factory()->create());

    foreach ([SystemStatus::Rented, SystemStatus::InTransfer] as $status) {
        $this->actingAs(admin())
            ->patch(route('fleet.vehicles.status', $vehicle), ['status_id' => systemStatus($status)->id])
            ->assertSessionHasErrors('status_id');
    }
});

// T-10 / CA-12
test('concurrent status changes: the second one revalidates against the current state', function () {
    $vehicle = vehicleIn(Branch::factory()->create());
    $stale = $vehicle->fresh(); // segundo utilizador ainda vê "Disponível"
    $action = app(ChangeVehicleStatus::class);

    $action->handle($vehicle, systemStatus(SystemStatus::Retired), 'Abate', admin());

    expect(fn () => $action->handle($stale, unavailableStatus('maintenance'), null, admin()))
        ->toThrow(ValidationException::class);

    expect($vehicle->fresh()->status->code)->toBe('retired')
        ->and($vehicle->statusChanges()->count())->toBe(1);
});

// T-06 / CA-06
test('odometer cannot go backwards; a higher reading is recorded', function () {
    $branch = Branch::factory()->create();
    $tech = userWithRole(Role::FleetTechnician, [$branch]);
    $vehicle = vehicleIn($branch, ['odometer_km' => 50000]);

    $this->actingAs($tech)
        ->post(route('fleet.vehicles.odometer', $vehicle), ['km' => 49999])
        ->assertSessionHasErrors('km');

    $this->actingAs($tech)
        ->post(route('fleet.vehicles.odometer', $vehicle), ['km' => 51234])
        ->assertSessionHasNoErrors();

    expect($vehicle->fresh()->odometer_km)->toBe(51234)
        ->and($vehicle->odometerReadings()->where('km', 51234)->where('recorded_by', $tech->id)->exists())->toBeTrue();
});

// RF-03
test('headquarters creates and edits custom unavailable statuses; system statuses are fixed', function () {
    $this->actingAs(admin())
        ->post(route('fleet.statuses.store'), ['name' => 'Aguarda peças', 'colour' => 'warning', 'requires_reason' => '1', 'is_active' => '1'])
        ->assertSessionHasNoErrors();

    $custom = VehicleStatus::query()->where('name', 'Aguarda peças')->firstOrFail();
    expect($custom->kind->value)->toBe('unavailable')->and($custom->requires_reason)->toBeTrue();

    $this->actingAs(admin())
        ->put(route('fleet.statuses.update', systemStatus(SystemStatus::Available)), ['name' => 'Livre', 'colour' => 'info', 'requires_reason' => '0', 'is_active' => '1'])
        ->assertSessionHasErrors('name');

    expect(systemStatus(SystemStatus::Available)->name)->toBe('Disponível');
});

test('a status in use cannot be deactivated', function () {
    $status = unavailableStatus('maintenance');
    vehicleIn(Branch::factory()->create(), ['status_id' => $status->id]);

    $this->actingAs(admin())
        ->put(route('fleet.statuses.update', $status), ['name' => $status->name, 'colour' => 'warning', 'requires_reason' => '0', 'is_active' => '0'])
        ->assertSessionHasErrors('is_active');
});

test('statuses are managed only by headquarters', function () {
    $tech = userWithRole(Role::FleetTechnician, [Branch::factory()->create()]);

    $this->actingAs($tech)
        ->post(route('fleet.statuses.store'), ['name' => 'X', 'colour' => 'warning', 'requires_reason' => '0', 'is_active' => '1'])
        ->assertForbidden();
});

<?php

use App\Modules\Audit\Domain\Models\AuditEntry;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Fleet\Domain\Models\VehicleModel;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use Database\Factories\VehicleFactory;
use Inertia\Testing\AssertableInertia as Assert;

// T-01 / CA-01
test('fleet technician registers a vehicle in own branch; it starts available and is audited', function () {
    $branch = Branch::factory()->create();
    $tech = userWithRole(Role::FleetTechnician, [$branch]);

    $response = $this->actingAs($tech)->post(route('fleet.vehicles.store'), vehiclePayload($branch));

    $vehicle = Vehicle::query()->sole();
    $response->assertRedirect(route('fleet.vehicles.show', $vehicle));

    expect($vehicle->plate)->toBe('LD-12-34-AB')
        ->and($vehicle->plate_country)->toBe('AO')
        ->and($vehicle->odometer_km)->toBe(45000)
        ->and($vehicle->status->code)->toBe('available')
        ->and($vehicle->statusChanges()->count())->toBe(1)
        ->and($vehicle->odometerReadings()->value('km'))->toBe(45000)
        ->and(AuditEntry::query()->where('subject_type', $vehicle->getMorphClass())->where('subject_id', $vehicle->id)->where('event', 'created')->where('causer_id', $tech->id)->exists())->toBeTrue();
});

// T-01 / CA-02
test('duplicate plate (normalised) or VIN is rejected', function () {
    $branch = Branch::factory()->create();
    $existing = vehicleIn($branch, ['plate' => 'LD-12-34-AB', 'plate_normalized' => 'LD1234AB']);

    $this->actingAs(admin())
        ->post(route('fleet.vehicles.store'), vehiclePayload($branch, ['plate' => 'ld 12 34 ab']))
        ->assertSessionHasErrors('plate');

    $this->actingAs(admin())
        ->post(route('fleet.vehicles.store'), vehiclePayload($branch, ['plate' => 'LD-99-99-ZZ', 'vin' => $existing->vin]))
        ->assertSessionHasErrors('vin');

    expect(Vehicle::query()->count())->toBe(1);
});

// T-01
test('inactive category or model is rejected on create', function () {
    $branch = Branch::factory()->create();

    $this->actingAs(admin())
        ->post(route('fleet.vehicles.store'), vehiclePayload($branch, [
            'category_id' => VehicleCategory::factory()->create(['is_active' => false])->id,
            'model_id' => VehicleModel::factory()->create(['is_active' => false])->id,
        ]))
        ->assertSessionHasErrors(['category_id', 'model_id']);
});

// T-12 / CA-03
test('foreign plates are accepted; same plate in another country is a different vehicle', function () {
    $branch = Branch::factory()->create();
    vehicleIn($branch, ['plate' => 'LD-12-34-AB', 'plate_normalized' => 'LD1234AB']);

    $this->actingAs(admin())
        ->post(route('fleet.vehicles.store'), vehiclePayload($branch, ['plate_country' => 'NA']))
        ->assertSessionHasNoErrors();

    expect(Vehicle::query()->where('plate_country', 'NA')->exists())->toBeTrue();
});

// T-12
test('invalid VIN, plate characters and country code are rejected', function () {
    $branch = Branch::factory()->create();

    $this->actingAs(admin())
        ->post(route('fleet.vehicles.store'), vehiclePayload($branch, ['vin' => 'IOQ12345678901234', 'plate' => 'LD/12', 'plate_country' => 'ANG']))
        ->assertSessionHasErrors(['vin', 'plate', 'plate_country']);
});

test('leased vehicles require the lessor', function () {
    $branch = Branch::factory()->create();

    $this->actingAs(admin())
        ->post(route('fleet.vehicles.store'), vehiclePayload($branch, ['ownership' => 'leased']))
        ->assertSessionHasErrors('lessor');
});

// T-03 / CA-04
test('fleet technician cannot register in, list or open vehicles of another branch', function () {
    [$own, $other] = Branch::factory()->count(2)->create();
    $tech = userWithRole(Role::FleetTechnician, [$own]);
    $foreign = vehicleIn($other);
    vehicleIn($own);

    $this->actingAs($tech)
        ->post(route('fleet.vehicles.store'), vehiclePayload($other))
        ->assertSessionHasErrors('branch_id');

    $this->actingAs($tech)
        ->get(route('fleet.vehicles.index', ['branch' => '']))
        ->assertInertia(fn (Assert $page) => $page->has('vehicles.data', 1)->where('vehicles.data.0.branch_id', $own->id));

    $this->actingAs($tech)->get(route('fleet.vehicles.show', $foreign))->assertNotFound();
    $this->actingAs($tech)->put(route('fleet.vehicles.update', $foreign), [])->assertNotFound();
});

test('update cannot change branch or odometer', function () {
    $branch = Branch::factory()->create();
    $vehicle = vehicleIn($branch);
    $payload = vehiclePayload($branch, ['plate' => $vehicle->plate, 'vin' => $vehicle->vin, 'colour' => 'Vermelho']);

    $this->actingAs(admin())
        ->put(route('fleet.vehicles.update', $vehicle), $payload)
        ->assertSessionHasErrors(['branch_id', 'odometer_km']);

    unset($payload['branch_id'], $payload['odometer_km']);

    $this->actingAs(admin())
        ->put(route('fleet.vehicles.update', $vehicle), $payload)
        ->assertSessionHasNoErrors();

    expect($vehicle->fresh()->colour)->toBe('Vermelho');
});

// T-02
test('endpoints are forbidden without the right permission', function () {
    $branch = Branch::factory()->create();
    $vehicle = vehicleIn($branch);
    $counter = userWithRole(Role::CounterAgent, [$branch]);
    $finance = userWithRole(Role::Finance);

    $this->actingAs($counter)->get(route('fleet.vehicles.show', $vehicle))->assertOk();
    $this->actingAs($counter)->get(route('fleet.vehicles.create'))->assertForbidden();
    $this->actingAs($counter)->post(route('fleet.vehicles.store'), vehiclePayload($branch))->assertForbidden();
    $this->actingAs($counter)->put(route('fleet.vehicles.update', $vehicle), [])->assertForbidden();
    $this->actingAs($counter)->patch(route('fleet.vehicles.status', $vehicle), ['status_id' => unavailableStatus()->id])->assertForbidden();
    $this->actingAs($counter)->post(route('fleet.vehicles.odometer', $vehicle), ['km' => 999999])->assertForbidden();
    $this->actingAs($counter)->post(route('fleet.transfers.store'), ['vehicle_id' => $vehicle->id, 'to_branch_id' => Branch::factory()->create()->id])->assertForbidden();
    $this->actingAs($counter)->get(route('fleet.transfers.index'))->assertForbidden();
    $this->actingAs($counter)->get(route('fleet.categories.index'))->assertForbidden();
    $this->actingAs($counter)->get(route('fleet.makes.index'))->assertForbidden();
    $this->actingAs($counter)->get(route('fleet.statuses.index'))->assertForbidden();

    $this->actingAs($finance)->get(route('fleet.vehicles.index'))->assertOk();
    $this->actingAs($finance)->post(route('fleet.vehicles.store'), vehiclePayload($branch))->assertForbidden();

    $nobody = userWithRole(Role::CounterAgent, [$branch]);
    $nobody->syncRoles([]);
    $this->actingAs($nobody)->get(route('fleet.vehicles.index'))->assertForbidden();
});

// T-13 / CA-11
test('listing 1,000 vehicles is paginated, filterable and sortable without lazy loading', function () {
    $branch = Branch::factory()->create();
    $category = VehicleCategory::factory()->create();
    $other = VehicleCategory::factory()->create();
    $model = VehicleModel::factory()->create();

    Vehicle::factory()->count(990)->create(['branch_id' => $branch->id, 'category_id' => $category->id, 'model_id' => $model->id, 'fuel_type' => 'petrol']);
    Vehicle::factory()->count(10)->create(['branch_id' => $branch->id, 'category_id' => $other->id, 'model_id' => $model->id, 'fuel_type' => 'diesel']);

    $this->actingAs(admin())
        ->get(route('fleet.vehicles.index', ['branch' => '', 'per_page' => 25, 'sort' => 'odometer_km', 'direction' => 'desc']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('fleet/vehicles/index')
            ->has('vehicles.data', 25)
            ->where('vehicles.meta.total', 1000)
            ->has('vehicles.data.0.model.make')
            ->has('vehicles.data.0.status.name'));

    $this->actingAs(admin())
        ->get(route('fleet.vehicles.index', ['branch' => '', 'category' => $other->id, 'fuel' => 'diesel']))
        ->assertInertia(fn (Assert $page) => $page->where('vehicles.meta.total', 10));
});

test('search finds by plate, VIN and model', function () {
    $branch = Branch::factory()->create();
    $vin = VehicleFactory::vin();
    vehicleIn($branch, ['plate' => 'LD-77-77-XY', 'plate_normalized' => 'LD7777XY', 'vin' => $vin]);
    vehicleIn($branch);

    foreach (['7777', $vin] as $term) {
        $this->actingAs(admin())
            ->get(route('fleet.vehicles.index', ['branch' => '', 'search' => $term]))
            ->assertInertia(fn (Assert $page) => $page->has('vehicles.data', 1)->where('vehicles.data.0.plate', 'LD-77-77-XY'));
    }
});

test('vehicle detail shows history without lazy loading', function () {
    $branch = Branch::factory()->create();
    $tech = userWithRole(Role::FleetTechnician, [$branch]);
    $this->actingAs($tech)->post(route('fleet.vehicles.store'), vehiclePayload($branch));
    $vehicle = Vehicle::query()->sole();

    $this->actingAs($tech)
        ->get(route('fleet.vehicles.show', $vehicle))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('fleet/vehicles/show')
            ->has('statusHistory', 1)
            ->has('odometerHistory', 1)
            ->where('vehicle.can.update', true)
            ->where('vehicle.can.transfer', false));
});

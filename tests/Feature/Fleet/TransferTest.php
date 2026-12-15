<?php

use App\Modules\Fleet\Domain\Enums\TransferStatus;
use App\Modules\Fleet\Domain\Models\VehicleTransfer;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use Inertia\Testing\AssertableInertia as Assert;

// T-07 / CA-07 / CA-08
test('complete transfer flow: request, dispatch at origin, receive at destination', function () {
    [$from, $to] = Branch::factory()->count(2)->create();
    $hq = userWithRole(Role::Management);
    $origin = userWithRole(Role::BranchManager, [$from]);
    $destination = userWithRole(Role::BranchManager, [$to]);
    $vehicle = vehicleIn($from, ['odometer_km' => 10000]);

    $this->actingAs($hq)
        ->post(route('fleet.transfers.store'), ['vehicle_id' => $vehicle->id, 'to_branch_id' => $to->id, 'expected_on' => now()->addDay()->toDateString()])
        ->assertSessionHasNoErrors();

    $transfer = VehicleTransfer::query()->withoutGlobalScopes()->sole();
    expect($transfer->status)->toBe(TransferStatus::Requested);

    // Destino não pode expedir.
    $this->actingAs($destination)
        ->patch(route('fleet.transfers.dispatch', $transfer), ['km' => 10050, 'fuel' => 4])
        ->assertForbidden();

    $this->actingAs($origin)
        ->patch(route('fleet.transfers.dispatch', $transfer), ['km' => 10050, 'fuel' => 4, 'driver_name' => 'Motorista Teste'])
        ->assertSessionHasNoErrors();

    expect($vehicle->fresh()->status->code)->toBe('in_transfer')
        ->and($transfer->fresh()->status)->toBe(TransferStatus::InTransit);

    // Origem não pode receber; km inferior à saída é rejeitado.
    $this->actingAs($origin)
        ->patch(route('fleet.transfers.receive', $transfer), ['km' => 10400, 'fuel' => 2])
        ->assertForbidden();

    $this->actingAs($destination)
        ->patch(route('fleet.transfers.receive', $transfer), ['km' => 10000, 'fuel' => 2])
        ->assertSessionHasErrors('km');

    $this->actingAs($destination)
        ->patch(route('fleet.transfers.receive', $transfer), ['km' => 10400, 'fuel' => 2])
        ->assertSessionHasNoErrors();

    $vehicle = $vehicle->fresh();
    expect($vehicle->branch_id)->toBe($to->id)
        ->and($vehicle->status->code)->toBe('available')
        ->and($vehicle->odometer_km)->toBe(10400)
        ->and($transfer->fresh()->status)->toBe(TransferStatus::Completed);
});

// T-08
test('branch manager cannot request transfers', function () {
    [$from, $to] = Branch::factory()->count(2)->create();
    $manager = userWithRole(Role::BranchManager, [$from, $to]);

    $this->actingAs($manager)
        ->post(route('fleet.transfers.store'), ['vehicle_id' => vehicleIn($from)->id, 'to_branch_id' => $to->id])
        ->assertForbidden();
});

// T-08 / RN-06
test('only one active transfer per vehicle; unavailable vehicles cannot be transferred', function () {
    [$from, $to, $third] = Branch::factory()->count(3)->create();
    $vehicle = vehicleIn($from);

    $this->actingAs(admin())->post(route('fleet.transfers.store'), ['vehicle_id' => $vehicle->id, 'to_branch_id' => $to->id])->assertSessionHasNoErrors();
    $this->actingAs(admin())->post(route('fleet.transfers.store'), ['vehicle_id' => $vehicle->id, 'to_branch_id' => $third->id])->assertSessionHasErrors('vehicle_id');

    $broken = vehicleIn($from, ['status_id' => unavailableStatus('maintenance')->id]);
    $this->actingAs(admin())->post(route('fleet.transfers.store'), ['vehicle_id' => $broken->id, 'to_branch_id' => $to->id])->assertSessionHasErrors('vehicle_id');

    $this->actingAs(admin())->post(route('fleet.transfers.store'), ['vehicle_id' => vehicleIn($from)->id, 'to_branch_id' => $from->id])->assertSessionHasErrors('to_branch_id');
});

// T-08
test('cancel is allowed while requested and rejected once in transit', function () {
    [$from, $to] = Branch::factory()->count(2)->create();
    $requested = VehicleTransfer::factory()->create(['vehicle_id' => vehicleIn($from)->id, 'to_branch_id' => $to->id]);

    $this->actingAs(admin())->patch(route('fleet.transfers.cancel', $requested))->assertSessionHasNoErrors();
    expect($requested->fresh()->status)->toBe(TransferStatus::Cancelled);

    $transfer = VehicleTransfer::factory()->create(['vehicle_id' => vehicleIn($from)->id, 'to_branch_id' => $to->id]);
    $this->actingAs(userWithRole(Role::BranchManager, [$from]))
        ->patch(route('fleet.transfers.dispatch', $transfer), ['km' => 999999, 'fuel' => 3])
        ->assertSessionHasNoErrors();

    $this->actingAs(admin())->patch(route('fleet.transfers.cancel', $transfer))->assertSessionHasErrors('transfer');
    expect($transfer->fresh()->status)->toBe(TransferStatus::InTransit);
});

// T-09 / CA-09
test('transfers are visible to origin and destination only', function () {
    [$from, $to, $third] = Branch::factory()->count(3)->create();
    $transfer = VehicleTransfer::factory()->create(['vehicle_id' => vehicleIn($from)->id, 'to_branch_id' => $to->id]);

    foreach ([$from, $to] as $branch) {
        $this->actingAs(userWithRole(Role::BranchManager, [$branch]))
            ->get(route('fleet.transfers.index', ['branch' => '']))
            ->assertInertia(fn (Assert $page) => $page->component('fleet/transfers/index')->has('transfers.data', 1));
    }

    $outsider = userWithRole(Role::BranchManager, [$third]);
    $this->actingAs($outsider)
        ->get(route('fleet.transfers.index', ['branch' => '']))
        ->assertInertia(fn (Assert $page) => $page->has('transfers.data', 0));
    $this->actingAs($outsider)
        ->patch(route('fleet.transfers.dispatch', $transfer), ['km' => 1, 'fuel' => 1])
        ->assertNotFound();
});

test('incoming/outgoing filter splits transfers of a branch', function () {
    [$a, $b] = Branch::factory()->count(2)->create();
    VehicleTransfer::factory()->create(['vehicle_id' => vehicleIn($a)->id, 'to_branch_id' => $b->id]);
    VehicleTransfer::factory()->create(['vehicle_id' => vehicleIn($b)->id, 'to_branch_id' => $a->id]);
    VehicleTransfer::factory()->create(['vehicle_id' => vehicleIn($b)->id, 'to_branch_id' => $a->id]);

    $this->actingAs(admin())
        ->get(route('fleet.transfers.index', ['branch' => $a->id, 'flow' => 'incoming']))
        ->assertInertia(fn (Assert $page) => $page->has('transfers.data', 2));
    $this->actingAs(admin())
        ->get(route('fleet.transfers.index', ['branch' => $a->id, 'flow' => 'outgoing']))
        ->assertInertia(fn (Assert $page) => $page->has('transfers.data', 1));
});

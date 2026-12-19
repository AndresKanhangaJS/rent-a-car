<?php

use App\Models\User;
use App\Modules\Fleet\Application\Actions\RegisterVehicle;
use App\Modules\Fleet\Domain\Enums\TransferStatus;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleTransfer;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

// RN-06 garantida pela BD (revisão de base de dados)
test('the database rejects a second active transfer for the same vehicle', function () {
    [$from, $to, $third] = Branch::factory()->count(3)->create();
    $vehicle = vehicleIn($from);
    VehicleTransfer::factory()->create(['vehicle_id' => $vehicle->id, 'to_branch_id' => $to->id]);

    expect(fn () => VehicleTransfer::factory()->create(['vehicle_id' => $vehicle->id, 'to_branch_id' => $third->id, 'status' => TransferStatus::InTransit]))
        ->toThrow(UniqueConstraintViolationException::class);

    // Concluídas/canceladas não contam.
    VehicleTransfer::factory()->count(2)->create(['vehicle_id' => $vehicle->id, 'to_branch_id' => $third->id, 'status' => TransferStatus::Completed]);
    expect(VehicleTransfer::query()->withoutGlobalScopes()->count())->toBe(3);
});

test('the database rejects a transfer to the same branch', function () {
    $branch = Branch::factory()->create();

    expect(fn () => VehicleTransfer::factory()->create(['vehicle_id' => vehicleIn($branch)->id, 'to_branch_id' => $branch->id]))
        ->toThrow(QueryException::class);
});

// Corrida validação/gravação → 422, não 500
test('a duplicate that slips past validation becomes a validation error', function () {
    $branch = Branch::factory()->create();
    $existing = vehicleIn($branch, ['plate' => 'LD-12-34-AB', 'plate_normalized' => 'LD1234AB']);
    $data = vehiclePayload($branch, ['plate_country' => 'AO', 'plate' => 'LD-12-34-AB']);

    try {
        app(RegisterVehicle::class)->handle($data, null);
        $this->fail('Esperava ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('plate');
    }

    try {
        app(RegisterVehicle::class)->handle([...$data, 'plate' => 'LD-99-99-ZZ', 'vin' => $existing->vin], null);
        $this->fail('Esperava ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('vin');
    }
});

// Históricos com a delegação do momento (ADR 004)
test('history rows keep the branch at the time of the event', function () {
    [$from, $to] = Branch::factory()->count(2)->create();
    $tech = userWithRole(Role::FleetTechnician, [$from]);
    $this->actingAs($tech)->post(route('fleet.vehicles.store'), vehiclePayload($from, ['odometer_km' => 100]));
    $vehicle = Vehicle::query()->sole();

    $this->actingAs(admin())->post(route('fleet.transfers.store'), ['vehicle_id' => $vehicle->id, 'to_branch_id' => $to->id]);
    $transfer = VehicleTransfer::query()->withoutGlobalScopes()->sole();
    $this->actingAs(userWithRole(Role::BranchManager, [$from]))->patch(route('fleet.transfers.dispatch', $transfer), ['km' => 150, 'fuel' => 4]);
    $this->actingAs(userWithRole(Role::BranchManager, [$to]))->patch(route('fleet.transfers.receive', $transfer), ['km' => 400, 'fuel' => 2]);

    expect($vehicle->statusChanges()->orderBy('id')->pluck('branch_id')->all())->toBe([$from->id, $from->id, $to->id])
        ->and($vehicle->odometerReadings()->orderBy('id')->pluck('branch_id', 'km')->all())->toBe([100 => $from->id, 150 => $from->id, 400 => $to->id]);
});

// Revisão de segurança: ficha da viatura sem fleet.transfers.view
test('roles without transfer permission see only a transfer summary on the vehicle page', function () {
    [$from, $to] = Branch::factory()->count(2)->create();
    $vehicle = vehicleIn($from);
    VehicleTransfer::factory()->create(['vehicle_id' => $vehicle->id, 'to_branch_id' => $to->id, 'notes' => 'Nota interna', 'driver_name' => 'Motorista Teste']);

    $this->actingAs(userWithRole(Role::CounterAgent, [$from]))
        ->get(route('fleet.vehicles.show', $vehicle))
        ->assertInertia(fn (Assert $page) => $page
            ->has('transfers', 1)
            ->where('transfers.0.to_branch.id', $to->id)
            ->missing('transfers.0.notes')
            ->missing('transfers.0.driver_name'));

    $this->actingAs(userWithRole(Role::BranchManager, [$from]))
        ->get(route('fleet.vehicles.show', $vehicle))
        ->assertInertia(fn (Assert $page) => $page->where('transfers.0.notes', 'Nota interna'));
});

test('demo seeder registers vehicles with history', function () {
    Notification::fake();
    $this->seed();

    expect(Vehicle::query()->withoutGlobalScopes()->count())->toBe(36)
        // Todas as viaturas com histórico do registo (os contratos de demonstração da Fase 5 acrescentam mais linhas).
        ->and(DB::table('vehicle_status_changes')->distinct()->count('vehicle_id'))->toBe(36)
        ->and(DB::table('vehicle_odometer_readings')->distinct()->count('vehicle_id'))->toBe(36)
        ->and(User::query()->count())->toBe(8)
        // Reservas de demonstração (Fase 4): confirmadas e pendentes, criadas pelas Actions.
        ->and(DB::table('reservations')->where('status', 'confirmed')->count())->toBeGreaterThan(0)
        ->and(DB::table('reservations')->where('status', 'pending')->count())->toBeGreaterThan(0)
        // Contratos de demonstração (Fase 5): um de cada estado por delegação.
        ->and(DB::table('rental_contracts')->pluck('status')->unique()->sort()->values()->all())->toBe(['active', 'closed', 'open', 'returned']);
});

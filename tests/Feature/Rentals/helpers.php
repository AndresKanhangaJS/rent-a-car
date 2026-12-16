<?php

use App\Models\User;
use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Customers\Domain\Models\Driver;
use App\Modules\Fleet\Domain\Enums\SystemStatus;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Fleet\Domain\Models\VehicleStatus;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Rentals\Application\Actions\CheckInRental;
use App\Modules\Rentals\Application\Actions\CheckOutRental;
use App\Modules\Rentals\Application\Actions\OpenRental;
use App\Modules\Rentals\Domain\Models\RentalContract;
use App\Modules\Reservations\Domain\Models\Reservation;
use Carbon\CarbonImmutable;

/**
 * Reservas (reservationSetup) + condutor principal elegível e um agente de balcão da delegação.
 *
 * @return array{branch: Branch, category: VehicleCategory, vehicles: list<Vehicle>, customer: Customer, driver: Driver, agent: User}
 */
function rentalSetup(int $vehicles = 1): array
{
    $ctx = reservationSetup($vehicles);
    $ctx['driver'] = driverFor($ctx['customer'], ['is_primary' => true]);
    $ctx['agent'] = userWithRole(Role::CounterAgent, [$ctx['branch']]);

    return $ctx;
}

function driverFor(Customer $customer, array $attributes = []): Driver
{
    return Driver::factory()->create(['customer_id' => $customer->id, ...$attributes]);
}

function openFromReservation(array $ctx, Reservation $reservation, ?User $by = null): RentalContract
{
    return app(OpenRental::class)->handle(['branch_id' => $ctx['branch']->id, 'reservation_id' => $reservation->id], $by ?? $ctx['agent'])[0];
}

function openWalkIn(array $ctx, Vehicle $vehicle, string $return, array $overrides = []): RentalContract
{
    return app(OpenRental::class)->handle([
        'branch_id' => $ctx['branch']->id, 'customer_id' => $ctx['customer']->id, 'driver_id' => $ctx['driver']->id,
        'vehicle_id' => $vehicle->id, 'return_branch_id' => $ctx['branch']->id,
        'expected_return_at' => CarbonImmutable::parse($return, 'Africa/Luanda')->utc(), 'extras' => [], ...$overrides,
    ], $ctx['agent'])[0];
}

function checkOutContract(array $ctx, RentalContract $contract, Vehicle $vehicle, array $overrides = []): RentalContract
{
    return app(CheckOutRental::class)->handle($contract, [
        'vehicle_id' => $vehicle->id, 'driver_id' => $ctx['driver']->id, 'out_km' => $vehicle->fresh()->odometer_km,
        'out_fuel' => 4, 'deposit_method' => 'cash', ...$overrides,
    ], $ctx['agent'])[0];
}

function checkInContract(array $ctx, RentalContract $contract, int $km, array $overrides = [], ?User $by = null): RentalContract
{
    return app(CheckInRental::class)->handle($contract, [
        'returned_at' => null, 'actual_return_branch_id' => $contract->return_branch_id, 'in_km' => $contract->fresh()->out_km + $km,
        'in_fuel' => 4, 'vehicle_status_id' => availableStatusId(), 'status_reason' => null, ...$overrides,
    ], $by ?? $ctx['agent'])[0];
}

function availableStatusId(): int
{
    return VehicleStatus::system(SystemStatus::Available)->id;
}

/**
 * Linhas do apuramento de um tipo.
 *
 * @return list<array<string, mixed>>
 */
function settlementLines(RentalContract $contract, string $type): array
{
    return array_values(array_filter((array) ($contract->fresh()->settlement['lines'] ?? []), fn (array $l) => $l['type'] === $type));
}

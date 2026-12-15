<?php

use App\Models\User;
use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Reservations\Application\Actions\SaveReservation;
use App\Modules\Reservations\Domain\Models\Reservation;
use Carbon\CarbonImmutable;

/**
 * Delegação com tarifário por categoria (pricingSetup), N viaturas disponíveis e um cliente elegível.
 *
 * @return array{branch: Branch, category: VehicleCategory, vehicles: list<Vehicle>, customer: Customer}
 */
function reservationSetup(int $vehicles = 1): array
{
    [$branch, , $category] = pricingSetup();

    return [
        'branch' => $branch,
        'category' => $category,
        'vehicles' => $vehicles > 0 ? array_map(fn () => vehicleIn($branch, ['category_id' => $category->id]), range(1, $vehicles)) : [],
        'customer' => customerIn($branch),
    ];
}

/** Data/hora local (Luanda) daqui a N horas, no formato do formulário. */
function inHours(int|float $hours): string
{
    return CarbonImmutable::now('Africa/Luanda')->addMinutes((int) round($hours * 60))->format('Y-m-d\TH:i');
}

/**
 * @param  array{branch: Branch, category: VehicleCategory, customer: Customer}  $ctx
 */
function reservationPayload(array $ctx, string $pickup, string $return, array $overrides = []): array
{
    return [
        'branch_id' => $ctx['branch']->id, 'customer_id' => $ctx['customer']->id, 'return_branch_id' => $ctx['branch']->id,
        'category_id' => $ctx['category']->id, 'pickup_at' => $pickup, 'return_at' => $return, 'manual_discount_bp' => 0,
        ...$overrides,
    ];
}

/**
 * Grava pela Action (sem HTTP).
 *
 * @param  array{branch: Branch, category: VehicleCategory, customer: Customer}  $ctx
 */
function reserve(array $ctx, string $pickup, string $return, bool $confirm = true, array $overrides = [], ?User $by = null): Reservation
{
    $by ??= userWithRole(Role::CounterAgent, [$ctx['branch']]);

    return app(SaveReservation::class)->handle(reservationPayload($ctx, $pickup, $return, $overrides), $by, null, $confirm)[0];
}

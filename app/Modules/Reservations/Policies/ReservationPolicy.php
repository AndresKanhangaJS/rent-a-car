<?php

namespace App\Modules\Reservations\Policies;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Reservations\Domain\Models\Reservation;

/** Spec Reservas §9: permissão + acesso à delegação de levantamento (RN-01). */
class ReservationPolicy
{
    public function __construct(private readonly BranchAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(Permission::ReservationsView->value);
    }

    public function view(User $user, Reservation $reservation): bool
    {
        return $this->viewAny($user) && $this->access->canAccess($user, $reservation->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(Permission::ReservationsCreate->value);
    }

    public function createInBranch(User $user, int $branchId): bool
    {
        return $this->create($user) && $this->access->canAccess($user, $branchId);
    }

    public function update(User $user, Reservation $reservation): bool
    {
        return $user->hasPermissionTo(Permission::ReservationsUpdate->value) && $this->access->canAccess($user, $reservation->branch_id);
    }

    public function cancel(User $user, Reservation $reservation): bool
    {
        return $user->hasPermissionTo(Permission::ReservationsCancel->value) && $this->access->canAccess($user, $reservation->branch_id);
    }

    public function manageSettings(User $user, int $branchId): bool
    {
        return $user->hasPermissionTo(Permission::ReservationsSettingsManage->value) && $this->access->canAccess($user, $branchId);
    }

    public function manageDiscountLimits(User $user): bool
    {
        return $user->hasPermissionTo(Permission::ReservationsDiscountLimitsManage->value);
    }
}

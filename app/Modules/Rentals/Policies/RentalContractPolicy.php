<?php

namespace App\Modules\Rentals\Policies;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Rentals\Domain\Models\RentalContract;

/**
 * Spec Contratos §9 (C8): permissão + acesso à delegação de levantamento; o check-in e o fecho também na delegação de
 * devolução (prevista ou real).
 */
class RentalContractPolicy
{
    public function __construct(private readonly BranchAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(Permission::RentalsView->value);
    }

    public function view(User $user, RentalContract $c): bool
    {
        return $this->viewAny($user) && $this->anyBranch($user, $c);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(Permission::RentalsCreate->value);
    }

    public function createInBranch(User $user, int $branchId): bool
    {
        return $this->create($user) && $this->access->canAccess($user, $branchId);
    }

    public function checkOut(User $user, RentalContract $c): bool
    {
        return $user->hasPermissionTo(Permission::RentalsCheckOut->value) && $this->access->canAccess($user, $c->branch_id);
    }

    public function extend(User $user, RentalContract $c): bool
    {
        return $user->hasPermissionTo(Permission::RentalsExtend->value) && $this->access->canAccess($user, $c->branch_id);
    }

    public function swap(User $user, RentalContract $c): bool
    {
        return $user->hasPermissionTo(Permission::RentalsSwap->value) && $this->access->canAccess($user, $c->branch_id);
    }

    public function checkIn(User $user, RentalContract $c): bool
    {
        return $user->hasPermissionTo(Permission::RentalsCheckIn->value) && $this->anyBranch($user, $c);
    }

    public function close(User $user, RentalContract $c): bool
    {
        return $user->hasPermissionTo(Permission::RentalsClose->value) && $this->anyBranch($user, $c);
    }

    public function approve(User $user, RentalContract $c): bool
    {
        return $user->hasPermissionTo(Permission::RentalsApprove->value) && $this->anyBranch($user, $c);
    }

    public function cancel(User $user, RentalContract $c): bool
    {
        return $user->hasPermissionTo(Permission::RentalsCancel->value) && $this->access->canAccess($user, $c->branch_id);
    }

    public function manageSettings(User $user, int $branchId): bool
    {
        return $user->hasPermissionTo(Permission::RentalsSettingsManage->value) && $this->access->canAccess($user, $branchId);
    }

    public function manageCatalog(User $user): bool
    {
        return $user->hasPermissionTo(Permission::RentalsCatalogManage->value);
    }

    private function anyBranch(User $user, RentalContract $c): bool
    {
        foreach ([$c->branch_id, $c->return_branch_id, $c->actual_return_branch_id] as $id) {
            if ($id !== null && $this->access->canAccess($user, $id)) {
                return true;
            }
        }

        return false;
    }
}

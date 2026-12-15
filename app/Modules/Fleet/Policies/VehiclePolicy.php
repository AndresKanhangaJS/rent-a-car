<?php

namespace App\Modules\Fleet\Policies;

use App\Models\User;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Organization\Application\BranchAccess;

/** Spec Frota §9 / RN-11: permissão + delegação acessível. */
class VehiclePolicy
{
    public function __construct(private readonly BranchAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(Permission::VehiclesView->value);
    }

    public function view(User $user, Vehicle $vehicle): bool
    {
        return $this->viewAny($user) && $this->access->canAccess($user, $vehicle->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(Permission::VehiclesCreate->value);
    }

    public function update(User $user, Vehicle $vehicle): bool
    {
        return $user->hasPermissionTo(Permission::VehiclesUpdate->value) && $this->access->canAccess($user, $vehicle->branch_id);
    }

    public function changeStatus(User $user, Vehicle $vehicle): bool
    {
        return $user->hasPermissionTo(Permission::VehiclesChangeStatus->value) && $this->access->canAccess($user, $vehicle->branch_id);
    }

    public function import(User $user): bool
    {
        return $user->hasPermissionTo(Permission::VehiclesImport->value);
    }

    /** Pedir transferência desta viatura (sede — D5). */
    public function transfer(User $user, Vehicle $vehicle): bool
    {
        return $user->hasPermissionTo(Permission::TransfersRequest->value) && $this->access->canAccess($user, $vehicle->branch_id);
    }
}

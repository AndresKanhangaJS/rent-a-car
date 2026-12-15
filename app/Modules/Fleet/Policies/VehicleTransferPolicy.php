<?php

namespace App\Modules\Fleet\Policies;

use App\Models\User;
use App\Modules\Fleet\Domain\Models\VehicleTransfer;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Organization\Application\BranchAccess;

/** Spec Frota §9: expedição pela origem, recepção pelo destino, pedido/cancelamento pela sede. */
class VehicleTransferPolicy
{
    public function __construct(private readonly BranchAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(Permission::TransfersView->value);
    }

    public function view(User $user, VehicleTransfer $transfer): bool
    {
        return $this->viewAny($user)
            && ($this->access->canAccess($user, $transfer->from_branch_id) || $this->access->canAccess($user, $transfer->to_branch_id));
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(Permission::TransfersRequest->value);
    }

    public function cancel(User $user, VehicleTransfer $transfer): bool
    {
        return $this->create($user) && $this->access->canAccess($user, $transfer->from_branch_id);
    }

    public function dispatch(User $user, VehicleTransfer $transfer): bool
    {
        return $user->hasPermissionTo(Permission::TransfersDispatch->value) && $this->access->canAccess($user, $transfer->from_branch_id);
    }

    public function receive(User $user, VehicleTransfer $transfer): bool
    {
        return $user->hasPermissionTo(Permission::TransfersReceive->value) && $this->access->canAccess($user, $transfer->to_branch_id);
    }
}

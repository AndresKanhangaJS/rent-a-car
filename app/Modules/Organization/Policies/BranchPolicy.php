<?php

namespace App\Modules\Organization\Policies;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Organization\Domain\Models\Branch;

class BranchPolicy
{
    public function __construct(private readonly BranchAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(Permission::BranchesView->value);
    }

    public function view(User $user, Branch $branch): bool
    {
        return $this->viewAny($user) && $this->access->canAccess($user, $branch->id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(Permission::BranchesCreate->value);
    }

    public function update(User $user, Branch $branch): bool
    {
        return $user->hasPermissionTo(Permission::BranchesUpdate->value) && $this->access->canAccess($user, $branch->id);
    }
}

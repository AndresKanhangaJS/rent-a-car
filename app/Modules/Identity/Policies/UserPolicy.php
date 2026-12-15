<?php

namespace App\Modules\Identity\Policies;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Organization\Application\BranchAccess;

class UserPolicy
{
    public function __construct(private readonly BranchAccess $access) {}

    public function viewAny(User $actor): bool
    {
        return $actor->hasPermissionTo(Permission::UsersView->value);
    }

    public function create(User $actor): bool
    {
        return $actor->hasPermissionTo(Permission::UsersCreate->value);
    }

    public function update(User $actor, User $user): bool
    {
        return $actor->hasPermissionTo(Permission::UsersUpdate->value) && $this->access->sharesBranch($actor, $user);
    }

    /** RN-08: ninguém altera o próprio papel, delegações ou estado. */
    public function manageAccess(User $actor, User $user): bool
    {
        return $actor->isNot($user) && $this->update($actor, $user);
    }
}

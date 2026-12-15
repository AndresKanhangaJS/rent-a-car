<?php

namespace App\Modules\Identity\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\Role;
use Illuminate\Support\Facades\DB;

class UpdateUser
{
    public function __construct(
        private readonly SyncUserAccess $syncAccess,
        private readonly GuardAdministrators $guard,
    ) {}

    /**
     * @param  list<int>  $branchIds
     */
    public function handle(User $user, string $name, string $email, Role $role, array $branchIds, User $actor): User
    {
        return DB::transaction(function () use ($user, $name, $email, $role, $branchIds, $actor) {
            if ($role !== Role::SystemAdministrator) {
                $this->guard->ensureAnotherActiveAdministrator($user);
            }

            $user->fill(['name' => $name, 'email' => $email]);

            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }

            $user->save();
            $this->syncAccess->handle($user, $role, $branchIds, $actor);

            return $user;
        });
    }
}

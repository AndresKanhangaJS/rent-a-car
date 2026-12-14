<?php

namespace App\Modules\Identity\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Cria a conta de um colaborador (sem password utilizável) e envia convite (RF-04).
 */
class CreateUser
{
    public function __construct(
        private readonly SyncUserAccess $syncAccess,
        private readonly SendInvitation $sendInvitation,
    ) {}

    /**
     * @param  list<int>  $branchIds
     */
    public function handle(string $name, string $email, Role $role, array $branchIds, User $actor): User
    {
        $user = DB::transaction(function () use ($name, $email, $role, $branchIds, $actor) {
            $user = new User;
            $user->forceFill([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make(Str::random(64)),
                'is_active' => true,
            ])->save();

            $this->syncAccess->handle($user, $role, $branchIds, $actor);

            return $user;
        });

        $this->sendInvitation->handle($user);

        return $user;
    }
}

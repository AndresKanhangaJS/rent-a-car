<?php

namespace App\Modules\Identity\Application\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Activa/desactiva um utilizador (RF-05/RF-06). Ao desactivar, invalida "remember me";
 * as sessões abertas são terminadas no pedido seguinte pelo middleware EnsureUserIsActive.
 */
class ChangeUserStatus
{
    public function __construct(private readonly GuardAdministrators $guard) {}

    public function handle(User $user, bool $active): User
    {
        return DB::transaction(function () use ($user, $active) {
            if (! $active) {
                $this->guard->ensureAnotherActiveAdministrator($user);
                $user->setRememberToken(Str::random(60));
            }

            $user->is_active = $active;
            $user->save();

            return $user;
        });
    }
}

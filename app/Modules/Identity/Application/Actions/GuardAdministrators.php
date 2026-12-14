<?php

namespace App\Modules\Identity\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * RN-09: tem de existir sempre pelo menos um Administrador de Sistema activo.
 *
 * Tem de ser a PRIMEIRA instrução da transacção que pode remover um administrador: o lock na linha
 * do papel funciona como mutex determinístico (evita que dois pedidos concorrentes removam os dois
 * últimos administradores) e, em REPEATABLE READ, garante que o snapshot é criado já com o lock obtido.
 */
class GuardAdministrators
{
    public function ensureAnotherActiveAdministrator(User $leaving): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('GuardAdministrators exige uma transacção activa.');
        }

        $adminRole = RoleModel::query()
            ->where('name', Role::SystemAdministrator->value)
            ->where('guard_name', 'web')
            ->lockForUpdate()
            ->firstOrFail();

        // Reler dentro do lock: o modelo pode ter sido carregado antes da transacção.
        $isAdmin = DB::table('model_has_roles')
            ->where('role_id', $adminRole->id)
            ->where('model_type', $leaving->getMorphClass())
            ->where('model_id', $leaving->id)
            ->exists();

        if (! $isAdmin) {
            return;
        }

        $others = User::query()
            ->where('is_active', true)
            ->whereKeyNot($leaving->id)
            ->whereHas('roles', fn ($q) => $q->whereKey($adminRole->id))
            ->count();

        if ($others === 0) {
            throw ValidationException::withMessages(['user' => 'Tem de existir pelo menos um administrador activo.']);
        }
    }
}

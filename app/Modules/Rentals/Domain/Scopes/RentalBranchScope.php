<?php

namespace App\Modules\Rentals\Domain\Scopes;

use App\Models\User;
use App\Modules\Organization\Application\BranchAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Isolamento dos contratos (ADR 004, spec Contratos C8): visíveis na delegação de levantamento e também na
 * delegação de devolução (prevista ou real), que faz o check-in. Sem utilizador autenticado não filtra (como BranchScope).
 *
 * @implements Scope<Model>
 */
class RentalBranchScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            return;
        }

        $access = app(BranchAccess::class);
        if ($access->hasGlobalAccess($user)) {
            return;
        }

        $ids = $access->branchIdsFor($user);
        $builder->where(fn (Builder $q) => $q->whereIn($model->qualifyColumn('branch_id'), $ids)
            ->orWhereIn($model->qualifyColumn('return_branch_id'), $ids)
            ->orWhereIn($model->qualifyColumn('actual_return_branch_id'), $ids));
    }
}

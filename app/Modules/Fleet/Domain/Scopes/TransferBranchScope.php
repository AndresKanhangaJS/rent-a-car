<?php

namespace App\Modules\Fleet\Domain\Scopes;

use App\Models\User;
use App\Modules\Organization\Application\BranchAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Transferências visíveis quando a origem OU o destino é acessível (spec Frota §4 / CA-11).
 * Sem utilizador autenticado não filtra (mesma regra do BranchScope).
 *
 * @implements Scope<Model>
 */
class TransferBranchScope implements Scope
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

        $builder->where(fn (Builder $q) => $q
            ->whereIn($model->qualifyColumn('from_branch_id'), $ids)
            ->orWhereIn($model->qualifyColumn('to_branch_id'), $ids));
    }
}

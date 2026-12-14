<?php

namespace App\Modules\Organization\Domain\Scopes;

use App\Models\User;
use App\Modules\Organization\Application\BranchAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Restringe consultas às delegações acessíveis ao utilizador autenticado.
 *
 * Sem utilizador autenticado (jobs, comandos, scheduler) não filtra: o código de sistema
 * é responsável por delimitar os dados que processa.
 *
 * @implements Scope<Model>
 */
class BranchScope implements Scope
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

        $builder->whereIn($model->qualifyColumn('branch_id'), $access->branchIdsFor($user));
    }
}

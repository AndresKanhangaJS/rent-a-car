<?php

namespace App\Modules\Payments\Domain\Scopes;

use App\Models\User;
use App\Modules\Organization\Application\BranchAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Isolamento das contas (ADR 004): visíveis na delegação do documento e, nos contratos, também na delegação de
 * devolução, que faz o acerto no fecho (como os contratos, spec Contratos C8).
 *
 * @implements Scope<Model>
 */
class PaymentAccountScope implements Scope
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
            ->orWhereIn($model->qualifyColumn('return_branch_id'), $ids));
    }
}

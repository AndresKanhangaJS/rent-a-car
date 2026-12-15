<?php

namespace App\Modules\Pricing\Policies;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Organization\Application\BranchAccess;
use Illuminate\Database\Eloquent\Model;

/**
 * Spec Preços §9 / RN-01 / RN-02: permissão + acesso à delegação do registo.
 * Aplica-se a RatePlan, Season e Extra; acordos usam CorporateAgreementPolicy.
 */
class PricingPolicy
{
    public function __construct(protected readonly BranchAccess $access) {}

    protected function managePermission(): Permission
    {
        return Permission::PricingManage;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(Permission::PricingView->value);
    }

    public function view(User $user, Model $model): bool
    {
        return $this->viewAny($user) && $this->access->canAccess($user, (int) $model->getAttribute('branch_id'));
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo($this->managePermission()->value);
    }

    public function update(User $user, Model $model): bool
    {
        return $this->create($user) && $this->access->canAccess($user, (int) $model->getAttribute('branch_id'));
    }

    /** Pode gerir preços nesta delegação (criação com delegação escolhida). */
    public function manageBranch(User $user, int $branchId): bool
    {
        return $this->create($user) && $this->access->canAccess($user, $branchId);
    }
}

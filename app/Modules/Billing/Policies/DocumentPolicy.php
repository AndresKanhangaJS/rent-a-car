<?php

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Domain\Models\Document;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Organization\Application\BranchAccess;

/** Spec Facturação §9: permissão + acesso à delegação do documento. */
class DocumentPolicy
{
    public function __construct(private readonly BranchAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(Permission::BillingView->value);
    }

    public function view(User $user, Document $d): bool
    {
        return $this->viewAny($user) && $this->access->canAccess($user, $d->branch_id);
    }

    public function creditNote(User $user, Document $d): bool
    {
        return $user->hasPermissionTo(Permission::BillingCreditNotes->value) && $this->access->canAccess($user, $d->branch_id);
    }

    public function cancel(User $user, Document $d): bool
    {
        return $user->hasPermissionTo(Permission::BillingCancel->value) && $this->access->canAccess($user, $d->branch_id);
    }

    public function issueInBranch(User $user, int $branchId): bool
    {
        return $user->hasPermissionTo(Permission::BillingIssue->value) && $this->access->canAccess($user, $branchId);
    }

    public function manageSeries(User $user): bool
    {
        return $user->hasPermissionTo(Permission::BillingSeriesManage->value);
    }

    public function manageSettings(User $user): bool
    {
        return $user->hasPermissionTo(Permission::BillingSettingsManage->value);
    }
}

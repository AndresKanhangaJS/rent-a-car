<?php

namespace App\Modules\Payments\Policies;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Payments\Domain\Models\PaymentAccount;

/** Spec Pagamentos §9: permissão + acesso à delegação do documento (nos contratos, também à de devolução). */
class PaymentAccountPolicy
{
    public function __construct(private readonly BranchAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(Permission::PaymentsView->value);
    }

    public function view(User $user, PaymentAccount $a): bool
    {
        return $this->viewAny($user) && $this->reaches($user, $a);
    }

    public function create(User $user, PaymentAccount $a): bool
    {
        return $user->hasPermissionTo(Permission::PaymentsCreate->value) && $this->reaches($user, $a);
    }

    public function refund(User $user, PaymentAccount $a): bool
    {
        return $user->hasPermissionTo(Permission::PaymentsRefund->value) && $this->reaches($user, $a);
    }

    public function void(User $user, PaymentAccount $a): bool
    {
        return $user->hasPermissionTo(Permission::PaymentsVoid->value) && $this->reaches($user, $a);
    }

    /** Pré-pagamento de uma reserva ainda sem conta. */
    public function createInBranch(User $user, int $branchId): bool
    {
        return $user->hasPermissionTo(Permission::PaymentsCreate->value) && $this->access->canAccess($user, $branchId);
    }

    /**
     * Delegações do documento a que o utilizador tem acesso (onde pode registar o movimento).
     *
     * @return list<int>
     */
    public function branches(User $user, PaymentAccount $a): array
    {
        return array_values(array_filter(array_unique(array_filter([$a->branch_id, $a->return_branch_id])), fn (int $id) => $this->access->canAccess($user, $id)));
    }

    private function reaches(User $user, PaymentAccount $a): bool
    {
        return $this->branches($user, $a) !== [];
    }
}

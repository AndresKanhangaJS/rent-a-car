<?php

namespace App\Modules\Customers\Policies;

use App\Models\User;
use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Organization\Application\BranchAccess;

/** Spec Clientes §9 / RN-09 / RN-11: permissão + acesso à delegação do cliente. */
class CustomerPolicy
{
    public function __construct(private readonly BranchAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(Permission::CustomersView->value);
    }

    public function view(User $user, Customer $customer): bool
    {
        return $this->viewAny($user) && $this->access->canAccess($user, $customer->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(Permission::CustomersCreate->value);
    }

    public function update(User $user, Customer $customer): bool
    {
        return $user->hasPermissionTo(Permission::CustomersUpdate->value) && $this->access->canAccess($user, $customer->branch_id);
    }

    public function updateFiscal(User $user, Customer $customer): bool
    {
        return $user->hasPermissionTo(Permission::CustomersUpdateFiscal->value) && $this->access->canAccess($user, $customer->branch_id);
    }

    public function block(User $user, Customer $customer): bool
    {
        return $user->hasPermissionTo(Permission::CustomersBlock->value) && $this->access->canAccess($user, $customer->branch_id);
    }

    public function import(User $user): bool
    {
        return $user->hasPermissionTo(Permission::CustomersImport->value);
    }
}

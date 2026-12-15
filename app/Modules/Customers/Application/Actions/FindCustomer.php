<?php

namespace App\Modules\Customers\Application\Actions;

use App\Modules\Customers\Domain\Models\Customer;

/** RF-10: API pública para outros módulos. Respeita o isolamento por delegação (BranchScope). */
class FindCustomer
{
    public function handle(int $id): ?Customer
    {
        return Customer::query()->with(['individual', 'company'])->find($id);
    }
}

<?php

namespace App\Modules\Customers\Application\Actions;

use App\Modules\Customers\Domain\Enums\CustomerStatus;
use App\Modules\Customers\Domain\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Spec §6: Activo ↔ Inactivo (RN-07: clientes desactivam-se, não se eliminam). */
class ChangeCustomerStatus
{
    public function handle(Customer $customer, bool $active): Customer
    {
        return DB::transaction(function () use ($customer, $active) {
            $locked = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $from = $active ? CustomerStatus::Inactive : CustomerStatus::Active;

            if ($locked->status !== $from) {
                throw ValidationException::withMessages(['status' => $locked->status === CustomerStatus::Blocked
                    ? 'Desbloqueie o cliente antes de o desactivar.'
                    : 'O cliente já está '.mb_strtolower($locked->status->label()).'.']);
            }

            $locked->status = $active ? CustomerStatus::Active : CustomerStatus::Inactive;
            $locked->save(); // auditado por LogsActivity (status)

            return $locked;
        });
    }
}

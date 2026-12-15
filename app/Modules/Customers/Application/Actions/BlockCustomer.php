<?php

namespace App\Modules\Customers\Application\Actions;

use App\Models\User;
use App\Modules\Customers\Domain\Enums\CustomerStatus;
use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Customers\Domain\Models\CustomerBlockReason;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** RF-06 / RN-05 / RN-11: bloquear (block = true) ou desbloquear, com motivo da lista e histórico. */
class BlockCustomer
{
    public function handle(Customer $customer, bool $block, CustomerBlockReason $reason, ?string $notes, User $by): Customer
    {
        return DB::transaction(function () use ($customer, $block, $reason, $notes, $by) {
            $locked = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();

            if ($block && $locked->status !== CustomerStatus::Active) {
                throw ValidationException::withMessages(['reason_id' => $locked->status === CustomerStatus::Blocked
                    ? 'O cliente já está bloqueado.'
                    : 'Só é possível bloquear clientes activos.']);
            }

            if (! $block && $locked->status !== CustomerStatus::Blocked) {
                throw ValidationException::withMessages(['reason_id' => 'O cliente não está bloqueado.']);
            }

            $locked->status = $block ? CustomerStatus::Blocked : CustomerStatus::Active;
            $locked->save();

            $locked->blocks()->create([
                'action' => $block ? 'block' : 'unblock',
                'reason_id' => $reason->id,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'user_id' => $by->id,
            ]);

            activity('customers')->event($block ? 'blocked' : 'unblocked')->causedBy($by)->performedOn($locked)
                ->withProperties(['reason' => $reason->name])
                ->log(($block ? 'Cliente bloqueado: ' : 'Cliente desbloqueado: ').$reason->name);

            return $locked;
        });
    }
}

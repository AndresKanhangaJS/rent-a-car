<?php

namespace App\Modules\Customers\Application\Actions;

use App\Modules\Customers\Domain\Models\CustomerBlockReason;

/** RF-11: lista de motivos de bloqueio (sede). Motivos usados não se eliminam; desactivam-se. */
class SaveBlockReason
{
    /**
     * @param  array<string, mixed>  $data  validado: name, is_active
     */
    public function handle(array $data, ?CustomerBlockReason $reason = null): CustomerBlockReason
    {
        $reason ??= new CustomerBlockReason(['sort_order' => (int) CustomerBlockReason::query()->max('sort_order') + 1]);
        $reason->fill($data)->save();

        activity('customers')->event($reason->wasRecentlyCreated ? 'block-reason-created' : 'block-reason-updated')
            ->performedOn($reason)->withProperties($data)->log("Motivo de bloqueio: {$reason->name}");

        return $reason;
    }
}

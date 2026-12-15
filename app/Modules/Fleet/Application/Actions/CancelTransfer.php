<?php

namespace App\Modules\Fleet\Application\Actions;

use App\Models\User;
use App\Modules\Fleet\Domain\Enums\TransferStatus;
use App\Modules\Fleet\Domain\Models\VehicleTransfer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** RF-09: só enquanto "Pedida". */
class CancelTransfer
{
    public function handle(VehicleTransfer $transfer, User $by): VehicleTransfer
    {
        return DB::transaction(function () use ($transfer, $by) {
            $locked = VehicleTransfer::query()->withoutGlobalScopes()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== TransferStatus::Requested) {
                throw ValidationException::withMessages(['transfer' => 'Só é possível cancelar transferências ainda não expedidas.']);
            }

            $locked->update(['status' => TransferStatus::Cancelled, 'cancelled_by' => $by->id, 'cancelled_at' => now()]);

            activity('fleet')->event('transfer-cancelled')->causedBy($by)->performedOn($locked)
                ->withProperties(['vehicle_id' => $locked->vehicle_id])->log('Transferência cancelada');

            return $locked;
        });
    }
}

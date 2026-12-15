<?php

namespace App\Modules\Fleet\Application\Actions;

use App\Models\User;
use App\Modules\Fleet\Application\VehicleHistory;
use App\Modules\Fleet\Domain\Enums\FuelLevel;
use App\Modules\Fleet\Domain\Enums\SystemStatus;
use App\Modules\Fleet\Domain\Enums\TransferStatus;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleStatus;
use App\Modules\Fleet\Domain\Models\VehicleTransfer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** RF-10 / RN-07 / CA-08: chegada ao destino → muda de delegação e fica "Disponível". */
class ReceiveTransfer
{
    public function __construct(private readonly VehicleHistory $history) {}

    public function handle(VehicleTransfer $transfer, int $km, FuelLevel $fuel, User $by): VehicleTransfer
    {
        return DB::transaction(function () use ($transfer, $km, $fuel, $by) {
            $vehicle = Vehicle::query()->withoutGlobalScopes()->whereKey($transfer->vehicle_id)->lockForUpdate()->firstOrFail();
            $locked = VehicleTransfer::query()->withoutGlobalScopes()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== TransferStatus::InTransit) {
                throw ValidationException::withMessages(['transfer' => 'Esta transferência não está em trânsito.']);
            }

            if ($km < (int) $locked->dispatch_km) {
                throw ValidationException::withMessages(['km' => 'A quilometragem de chegada não pode ser inferior à de saída ('.number_format((int) $locked->dispatch_km, 0, ',', '.').' km).']);
            }

            $vehicle->forceFill(['branch_id' => $locked->to_branch_id])->save();
            $this->history->recordOdometer($vehicle, $km, 'transfer', $by, 'km');
            $this->history->changeStatus($vehicle, VehicleStatus::system(SystemStatus::Available), null, $by);

            $locked->update([
                'status' => TransferStatus::Completed,
                'received_by' => $by->id,
                'received_at' => now(),
                'receive_km' => $km,
                'receive_fuel' => $fuel,
            ]);

            activity('fleet')->event('transfer-received')->causedBy($by)->performedOn($locked)
                ->withProperties(['vehicle_id' => $vehicle->id, 'km' => $km, 'branch_id' => $locked->to_branch_id])
                ->log('Transferência recebida');

            return $locked;
        });
    }
}

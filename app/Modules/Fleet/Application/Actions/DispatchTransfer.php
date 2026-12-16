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
use App\Modules\Reservations\Application\Actions\ReservationAvailability;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** RF-10: saída da origem → viatura "Em transferência". */
class DispatchTransfer
{
    public function __construct(
        private readonly VehicleHistory $history,
        private readonly ReservationAvailability $reservations,
    ) {}

    public function handle(VehicleTransfer $transfer, int $km, FuelLevel $fuel, ?string $driver, User $by): VehicleTransfer
    {
        return DB::transaction(function () use ($transfer, $km, $fuel, $driver, $by) {
            $vehicle = Vehicle::query()->withoutGlobalScopes()->with('status')->whereKey($transfer->vehicle_id)->lockForUpdate()->firstOrFail();
            $locked = VehicleTransfer::query()->withoutGlobalScopes()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== TransferStatus::Requested) {
                throw ValidationException::withMessages(['transfer' => 'Esta transferência já não pode ser expedida.']);
            }

            if (! $vehicle->status->isSystem(SystemStatus::Available)) {
                throw ValidationException::withMessages(['transfer' => "A viatura está «{$vehicle->status->name}» e não pode ser expedida."]);
            }

            // Spec Reservas R18: a viatura pode ter sido atribuída a uma reserva depois do pedido.
            if ($this->reservations->vehicleHasActiveReservations($vehicle->id)) {
                throw ValidationException::withMessages(['transfer' => 'A viatura está atribuída a uma reserva activa. Retire a atribuição antes de a expedir.']);
            }

            $this->history->recordOdometer($vehicle, $km, 'transfer', $by, 'km');
            $this->history->changeStatus($vehicle, VehicleStatus::system(SystemStatus::InTransfer), null, $by);

            $locked->update([
                'status' => TransferStatus::InTransit,
                'dispatched_by' => $by->id,
                'dispatched_at' => now(),
                'dispatch_km' => $km,
                'dispatch_fuel' => $fuel,
                'driver_name' => $driver !== null && trim($driver) !== '' ? trim($driver) : null,
            ]);

            activity('fleet')->event('transfer-dispatched')->causedBy($by)->performedOn($locked)
                ->withProperties(['vehicle_id' => $vehicle->id, 'km' => $km])->log('Transferência expedida');

            return $locked;
        });
    }
}

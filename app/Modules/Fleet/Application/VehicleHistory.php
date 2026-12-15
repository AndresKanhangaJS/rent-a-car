<?php

namespace App\Modules\Fleet\Application;

use App\Models\User;
use App\Modules\Fleet\Domain\Enums\SystemStatus;
use App\Modules\Fleet\Domain\Models\OdometerReading;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleStatus;
use App\Modules\Fleet\Domain\Models\VehicleStatusChange;
use Illuminate\Validation\ValidationException;

/**
 * Escrita dos históricos (estado e km). Chamado apenas dentro das transacções das Actions,
 * com a viatura já bloqueada (`lockForUpdate`).
 */
class VehicleHistory
{
    public function changeStatus(Vehicle $vehicle, VehicleStatus $to, ?string $reason, ?User $by): void
    {
        $from = $vehicle->status_id;

        $vehicle->forceFill([
            'status_id' => $to->id,
            'retired_on' => $to->isSystem(SystemStatus::Retired) ? now('Africa/Luanda')->toDateString() : $vehicle->retired_on,
        ])->save();
        $vehicle->setRelation('status', $to);

        VehicleStatusChange::query()->create([
            'vehicle_id' => $vehicle->id,
            'branch_id' => $vehicle->branch_id,
            'from_status_id' => $from,
            'to_status_id' => $to->id,
            'reason' => $reason,
            'changed_by' => $by?->id,
        ]);
    }

    /** Regista km (RN-05: nunca inferior ao actual). Igual ao actual não gera registo. */
    public function recordOdometer(Vehicle $vehicle, int $km, string $source, ?User $by, string $field = 'km'): void
    {
        if ($km < $vehicle->odometer_km) {
            throw ValidationException::withMessages([
                $field => 'A quilometragem não pode ser inferior a '.number_format($vehicle->odometer_km, 0, ',', '.').' km.',
            ]);
        }

        if ($km === $vehicle->odometer_km && $vehicle->odometerReadings()->exists()) {
            return;
        }

        $vehicle->forceFill(['odometer_km' => $km])->save();

        OdometerReading::query()->create([
            'vehicle_id' => $vehicle->id,
            'branch_id' => $vehicle->branch_id,
            'km' => $km,
            'source' => $source,
            'recorded_by' => $by?->id,
        ]);
    }
}

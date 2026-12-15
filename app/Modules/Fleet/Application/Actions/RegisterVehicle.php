<?php

namespace App\Modules\Fleet\Application\Actions;

use App\Models\User;
use App\Modules\Fleet\Application\VehicleHistory;
use App\Modules\Fleet\Domain\Enums\SystemStatus;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleStatus;
use Illuminate\Support\Facades\DB;

/** RF-05 / CA-01: nova viatura entra "Disponível", com registo inicial de estado e km. */
class RegisterVehicle
{
    public function __construct(private readonly VehicleHistory $history) {}

    /**
     * @param  array<string, mixed>  $data  dados validados (VehicleRequest / importador)
     */
    public function handle(array $data, ?User $by, string $source = 'manual'): Vehicle
    {
        return DB::transaction(function () use ($data, $by, $source) {
            $available = VehicleStatus::system(SystemStatus::Available);
            $km = (int) $data['odometer_km'];

            $vehicle = new Vehicle([
                ...$data,
                'plate' => mb_strtoupper(trim((string) $data['plate'])),
                'plate_normalized' => Vehicle::normalizePlate((string) $data['plate']),
                'status_id' => $available->id,
                'odometer_km' => 0,
            ]);
            $vehicle->save();

            $this->history->changeStatus($vehicle, $available, null, $by);
            $this->history->recordOdometer($vehicle, $km, $source, $by, 'odometer_km');

            return $vehicle;
        });
    }
}

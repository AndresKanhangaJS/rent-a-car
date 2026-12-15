<?php

namespace App\Modules\Fleet\Application\Actions;

use App\Modules\Fleet\Application\VehicleRules;
use App\Modules\Fleet\Domain\Models\Vehicle;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** RF-05: dados descritivos. Delegação, estado e km mudam só pelas Actions próprias. */
class UpdateVehicle
{
    private const array LOCKED = ['branch_id', 'status_id', 'odometer_km', 'retired_on'];

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Vehicle $vehicle, array $data): Vehicle
    {
        try {
            return DB::transaction(function () use ($vehicle, $data) {
                $data = array_diff_key($data, array_flip(self::LOCKED));

                if (isset($data['plate'])) {
                    $data['plate'] = mb_strtoupper(trim((string) $data['plate']));
                    $data['plate_normalized'] = Vehicle::normalizePlate($data['plate']);
                }

                $vehicle->update($data);

                return $vehicle;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw VehicleRules::fromUniqueViolation($e);
        }
    }
}

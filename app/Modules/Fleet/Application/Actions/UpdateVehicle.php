<?php

namespace App\Modules\Fleet\Application\Actions;

use App\Modules\Fleet\Application\VehicleRules;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Reservations\Application\Actions\ReservationAvailability;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** RF-05: dados descritivos. Delegação, estado e km mudam só pelas Actions próprias. */
class UpdateVehicle
{
    public function __construct(private readonly ReservationAvailability $reservations) {}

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

                // Spec Reservas: uma viatura atribuída a reservas activas não muda de categoria nem de modelo.
                $locked = Vehicle::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($vehicle->id);
                $retargets = (isset($data['category_id']) && (int) $data['category_id'] !== $locked->category_id)
                    || (isset($data['model_id']) && (int) $data['model_id'] !== $locked->model_id);
                if ($retargets && $this->reservations->vehicleHasActiveReservations($locked->id)) {
                    throw ValidationException::withMessages(['category_id' => 'A viatura está atribuída a reservas activas. Retire a atribuição antes de mudar a categoria ou o modelo.']);
                }

                $vehicle->update($data);

                return $vehicle;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw VehicleRules::fromUniqueViolation($e);
        }
    }
}

<?php

namespace App\Modules\Fleet\Application\Actions;

use App\Models\User;
use App\Modules\Fleet\Application\VehicleHistory;
use App\Modules\Fleet\Domain\Models\Vehicle;
use Illuminate\Support\Facades\DB;

/** RF-08 / RN-05. */
class RecordOdometer
{
    public function __construct(private readonly VehicleHistory $history) {}

    public function handle(Vehicle $vehicle, int $km, User $by): Vehicle
    {
        return DB::transaction(function () use ($vehicle, $km, $by) {
            $locked = Vehicle::query()->whereKey($vehicle->id)->lockForUpdate()->firstOrFail();
            $this->history->recordOdometer($locked, $km, 'manual', $by);

            return $locked;
        });
    }
}

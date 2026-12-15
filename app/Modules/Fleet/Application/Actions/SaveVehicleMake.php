<?php

namespace App\Modules\Fleet\Application\Actions;

use App\Modules\Fleet\Domain\Models\VehicleMake;

/** RF-02 / D7. */
class SaveVehicleMake
{
    /**
     * @param  array<string, mixed>  $data  validado (MakeRequest)
     */
    public function handle(array $data, ?VehicleMake $make = null): VehicleMake
    {
        $make ??= new VehicleMake;
        $make->fill($data)->save();

        return $make;
    }
}

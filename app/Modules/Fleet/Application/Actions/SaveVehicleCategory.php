<?php

namespace App\Modules\Fleet\Application\Actions;

use App\Modules\Fleet\Domain\Models\VehicleCategory;

/** RF-01 / RN-09: código imutável após criação; nunca eliminada. */
class SaveVehicleCategory
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?VehicleCategory $category = null): VehicleCategory
    {
        if ($category !== null) {
            unset($data['code']);
        }

        $category ??= new VehicleCategory;
        $category->fill($data)->save();

        return $category;
    }
}

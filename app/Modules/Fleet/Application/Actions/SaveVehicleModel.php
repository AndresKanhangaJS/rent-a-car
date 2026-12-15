<?php

namespace App\Modules\Fleet\Application\Actions;

use App\Modules\Fleet\Domain\Models\VehicleModel;

/** RF-02 / D7. A marca de um modelo não muda depois de criado. */
class SaveVehicleModel
{
    /**
     * @param  array<string, mixed>  $data  validado (ModelRequest)
     */
    public function handle(array $data, ?VehicleModel $model = null): VehicleModel
    {
        if ($model !== null) {
            unset($data['make_id']);
        }

        $model ??= new VehicleModel;
        $model->fill($data)->save();

        return $model;
    }
}

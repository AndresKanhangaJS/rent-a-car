<?php

namespace App\Modules\Rentals\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Troca de viatura durante o contrato (C6). Registo imutável. */
#[Fillable(['contract_id', 'from_vehicle_id', 'to_vehicle_id', 'from_km', 'from_fuel', 'to_km', 'to_fuel', 'from_status_id', 'reason', 'created_by', 'created_at'])]
class RentalVehicleSwap extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'rental_vehicle_swaps';

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'from_vehicle_id' => 'integer', 'to_vehicle_id' => 'integer', 'from_km' => 'integer', 'to_km' => 'integer', 'from_fuel' => 'integer', 'to_fuel' => 'integer'];
    }
}

<?php

namespace App\Modules\Rentals\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Condutor adicional do contrato (RN-02). Chave composta: só se insere e lê (sem actualizações por chave). */
#[Fillable(['contract_id', 'driver_id'])]
class RentalAdditionalDriver extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'contract_id';

    protected $table = 'rental_additional_drivers';

    protected function casts(): array
    {
        return ['driver_id' => 'integer'];
    }
}

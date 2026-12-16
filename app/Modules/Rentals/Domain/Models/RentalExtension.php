<?php

namespace App\Modules\Rentals\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Prolongamento (C4). Registo imutável. */
#[Fillable(['contract_id', 'previous_return_at', 'new_return_at', 'previous_total', 'new_total', 'kept_previous_price', 'created_by', 'created_at'])]
class RentalExtension extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'rental_extensions';

    protected function casts(): array
    {
        return ['previous_return_at' => 'datetime', 'new_return_at' => 'datetime', 'created_at' => 'datetime', 'previous_total' => 'integer', 'new_total' => 'integer', 'kept_previous_price' => 'boolean'];
    }
}

<?php

namespace App\Modules\Rentals\Domain\Models;

use App\Modules\Rentals\Domain\Enums\AdjustmentKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Ajuste manual no fecho (C9): valor negativo reduz o total. Registo imutável. */
#[Fillable(['contract_id', 'kind', 'amount', 'reason', 'created_by', 'created_at'])]
class RentalAdjustment extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'rental_adjustments';

    protected function casts(): array
    {
        return ['kind' => AdjustmentKind::class, 'amount' => 'integer', 'created_at' => 'datetime'];
    }
}

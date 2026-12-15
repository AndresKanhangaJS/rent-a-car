<?php

namespace App\Modules\Pricing\Domain\Models;

use App\Modules\Pricing\Domain\Enums\RateUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Escalão de duração [from_hours, to_hours) com unidade e valor (P12). Auditado através do item.
 *
 * @property int $id
 * @property int $rate_plan_item_id
 * @property RateUnit $unit
 * @property int $from_hours
 * @property int|null $to_hours
 * @property int $amount
 */
#[Fillable(['rate_plan_item_id', 'unit', 'from_hours', 'to_hours', 'amount'])]
class RatePlanBand extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['unit' => RateUnit::class, 'from_hours' => 'integer', 'to_hours' => 'integer', 'amount' => 'integer'];
    }

    public function contains(int $hours): bool
    {
        return $hours >= $this->from_hours && ($this->to_hours === null || $hours < $this->to_hours);
    }
}

<?php

namespace App\Modules\Pricing\Domain\Models;

use App\Modules\Organization\Domain\Concerns\BelongsToBranch;
use App\Modules\Pricing\Domain\Concerns\LogsPricingActivity;
use App\Modules\Pricing\Domain\Enums\ChargeUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Extra da delegação (RF-05, P6).
 *
 * @property int $id
 * @property int $branch_id
 * @property string $code
 * @property string $name
 * @property ChargeUnit $charge_unit
 * @property string $currency
 * @property int $amount
 * @property int|null $max_amount
 * @property int $max_quantity
 * @property string|null $tax_code
 * @property bool $is_active
 */
#[Fillable(['branch_id', 'code', 'name', 'charge_unit', 'currency', 'amount', 'max_amount', 'max_quantity', 'tax_code', 'is_active'])]
class Extra extends Model
{
    use BelongsToBranch, LogsPricingActivity;

    protected $attributes = ['is_active' => true, 'max_quantity' => 1, 'currency' => Currency::DEFAULT];

    protected function casts(): array
    {
        return [
            'charge_unit' => ChargeUnit::class, 'amount' => 'integer', 'max_amount' => 'integer',
            'max_quantity' => 'integer', 'is_active' => 'boolean',
        ];
    }
}

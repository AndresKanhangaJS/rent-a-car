<?php

namespace App\Modules\Pricing\Domain\Models;

use App\Modules\Organization\Domain\Concerns\BelongsToBranch;
use App\Modules\Pricing\Domain\Concerns\LogsPricingActivity;
use App\Modules\Pricing\Domain\Enums\AgreementMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Acordo corporativo com uma empresa cliente (RF-07, P9).
 * `unlimited_km` = substitui por ilimitada; `km_included_per_day` = substitui pelo limite; ambos vazios = do tarifário.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $customer_id
 * @property string $code
 * @property Carbon $valid_from
 * @property Carbon|null $valid_to
 * @property AgreementMode $mode
 * @property string $currency
 * @property int|null $discount_bp
 * @property bool $discount_includes_extras
 * @property int|null $rate_plan_id
 * @property int|null $deposit_amount
 * @property int|null $km_included_per_day
 * @property bool $unlimited_km
 * @property bool $is_active
 * @property string|null $notes
 * @property-read RatePlan|null $ratePlan
 */
#[Fillable(['branch_id', 'customer_id', 'code', 'valid_from', 'valid_to', 'mode', 'currency', 'discount_bp', 'discount_includes_extras', 'rate_plan_id', 'deposit_amount', 'km_included_per_day', 'unlimited_km', 'is_active', 'notes'])]
class CorporateAgreement extends Model
{
    use BelongsToBranch, LogsPricingActivity;

    protected $attributes = ['is_active' => true, 'unlimited_km' => false, 'discount_includes_extras' => false, 'currency' => 'AOA'];

    protected function casts(): array
    {
        return [
            'valid_from' => 'date', 'valid_to' => 'date', 'mode' => AgreementMode::class,
            'discount_bp' => 'integer', 'deposit_amount' => 'integer', 'km_included_per_day' => 'integer',
            'unlimited_km' => 'boolean', 'is_active' => 'boolean', 'discount_includes_extras' => 'boolean',
        ];
    }

    /** @return BelongsTo<RatePlan, $this> */
    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeApplicableOn(Builder $query, string $date): void
    {
        $query->where('is_active', true)->where('valid_from', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $date));
    }
}

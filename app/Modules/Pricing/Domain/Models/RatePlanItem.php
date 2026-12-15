<?php

namespace App\Modules\Pricing\Domain\Models;

use App\Modules\Organization\Domain\Concerns\BelongsToBranch;
use App\Modules\Pricing\Domain\Concerns\LogsPricingActivity;
use App\Modules\Pricing\Domain\Enums\TargetType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Preço de um alvo (categoria/modelo/viatura), opcionalmente para uma época (RF-02, RF-03).
 *
 * @property int $id
 * @property int $rate_plan_id
 * @property int $branch_id
 * @property TargetType $target_type
 * @property int $target_id
 * @property int|null $season_id
 * @property int|null $km_included_per_day
 * @property int $extra_km_amount
 * @property int $deposit_amount
 * @property-read RatePlan $plan
 * @property-read Season|null $season
 * @property-read Collection<int, RatePlanBand> $bands
 */
#[Fillable(['rate_plan_id', 'branch_id', 'target_type', 'target_id', 'season_id', 'km_included_per_day', 'extra_km_amount', 'deposit_amount'])]
class RatePlanItem extends Model
{
    use BelongsToBranch, LogsPricingActivity;

    protected $attributes = ['extra_km_amount' => 0, 'deposit_amount' => 0];

    protected function casts(): array
    {
        return [
            'target_type' => TargetType::class, 'target_id' => 'integer', 'season_id' => 'integer',
            'km_included_per_day' => 'integer', 'extra_km_amount' => 'integer', 'deposit_amount' => 'integer',
        ];
    }

    /** @return BelongsTo<RatePlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class, 'rate_plan_id');
    }

    /** @return BelongsTo<Season, $this> */
    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    /** @return HasMany<RatePlanBand, $this> */
    public function bands(): HasMany
    {
        return $this->hasMany(RatePlanBand::class)->orderBy('from_hours');
    }
}

<?php

namespace App\Modules\Pricing\Domain\Models;

use App\Modules\Organization\Domain\Concerns\BelongsToBranch;
use App\Modules\Pricing\Domain\Concerns\LogsPricingActivity;
use Database\Factories\RatePlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Tarifário da delegação (RF-01). Não se elimina (RN-12).
 *
 * @property int $id
 * @property int $branch_id
 * @property string $code
 * @property string $name
 * @property string $currency
 * @property bool $prices_include_tax
 * @property string $tax_code
 * @property Carbon $valid_from
 * @property Carbon|null $valid_to
 * @property int|null $min_hours
 * @property int|null $max_hours
 * @property bool $is_active
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property-read Collection<int, RatePlanItem> $items
 */
#[Fillable(['branch_id', 'code', 'name', 'currency', 'prices_include_tax', 'tax_code', 'valid_from', 'valid_to', 'min_hours', 'max_hours', 'is_active', 'notes'])]
#[UseFactory(RatePlanFactory::class)]
class RatePlan extends Model
{
    /** @use HasFactory<RatePlanFactory> */
    use BelongsToBranch, HasFactory, LogsPricingActivity;

    protected $attributes = ['is_active' => false, 'prices_include_tax' => true, 'currency' => Currency::DEFAULT];

    protected function casts(): array
    {
        return [
            'prices_include_tax' => 'boolean', 'valid_from' => 'date', 'valid_to' => 'date',
            'min_hours' => 'integer', 'max_hours' => 'integer', 'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<RatePlanItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(RatePlanItem::class);
    }

    /**
     * Activos e em vigor numa data (Y-m-d).
     *
     * @param  Builder<self>  $query
     */
    public function scopeApplicableOn(Builder $query, string $date): void
    {
        $query->where('is_active', true)->where('valid_from', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $date));
    }
}

<?php

namespace App\Modules\Pricing\Domain\Models;

use App\Modules\Pricing\Domain\Concerns\LogsPricingActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Taxa de imposto com vigência (P8, ADR 006). Global (sede).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property int $rate_bp
 * @property Carbon $valid_from
 * @property Carbon|null $valid_to
 * @property bool $is_active
 */
#[Fillable(['code', 'name', 'rate_bp', 'valid_from', 'valid_to', 'is_active'])]
class TaxRate extends Model
{
    use LogsPricingActivity;

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['rate_bp' => 'integer', 'valid_from' => 'date', 'valid_to' => 'date', 'is_active' => 'boolean'];
    }

    /** RN-09: taxa em vigor numa data (calendário de Luanda). */
    public static function inForce(string $code, string $date): ?self
    {
        return self::query()->where('code', $code)->where('is_active', true)
            ->where('valid_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $date))
            ->orderByDesc('valid_from')->first();
    }
}

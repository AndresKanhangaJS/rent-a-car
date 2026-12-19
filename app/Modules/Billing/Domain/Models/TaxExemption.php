<?php

namespace App\Modules\Billing\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Motivo de isenção com vigência (F9, RN-04), ligado a um código de imposto de Preços com taxa 0.
 *
 * @property int $id
 * @property string $code
 * @property string $tax_code
 * @property string $description
 * @property string $legal_basis
 * @property Carbon $valid_from
 * @property Carbon|null $valid_to
 * @property bool $is_active
 */
#[Table('billing_tax_exemptions')]
#[Fillable(['code', 'tax_code', 'description', 'legal_basis', 'valid_from', 'valid_to', 'is_active'])]
class TaxExemption extends Model
{
    use LogsActivity;

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['valid_from' => 'date', 'valid_to' => 'date', 'is_active' => 'boolean'];
    }

    public static function inForce(string $taxCode, string $date): ?self
    {
        return self::query()->where('tax_code', $taxCode)->where('is_active', true)->where('valid_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $date))
            ->orderByDesc('valid_from')->first();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('billing')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}

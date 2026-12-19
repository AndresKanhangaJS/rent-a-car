<?php

namespace App\Modules\Rentals\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Item da lista de verificação (C11), gerido pela sede.
 *
 * @property int $id
 * @property string $name
 * @property int $sort_order
 * @property bool $is_active
 * @property int|null $reference_amount C27: valor de referência de um item em falta
 * @property string|null $currency
 */
#[Fillable(['name', 'sort_order', 'is_active', 'reference_amount', 'currency'])]
class RentalChecklistItem extends Model
{
    use LogsActivity;

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer', 'reference_amount' => 'integer'];
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('sort_order')->orderBy('name');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('rentals')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}

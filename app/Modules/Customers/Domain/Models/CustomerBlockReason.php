<?php

namespace App\Modules\Customers\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Motivo de bloqueio/desbloqueio (lista configurável pela sede — D7).
 *
 * @property int $id
 * @property string $name
 * @property bool $is_active
 * @property int $sort_order
 */
#[Fillable(['name', 'is_active', 'sort_order'])]
class CustomerBlockReason extends Model
{
    protected $attributes = ['is_active' => true, 'sort_order' => 0];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}

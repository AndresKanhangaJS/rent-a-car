<?php

namespace App\Modules\Pricing\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Moeda (P15). AOA é a padrão e não se desactiva.
 * Chave textual (ISO 4217): auditada na Action SaveCurrency (o activity_log usa subject_id numérico).
 *
 * @property string $code
 * @property string $name
 * @property string $symbol
 * @property int $decimals
 * @property bool $is_default
 * @property bool $is_active
 */
#[Fillable(['code', 'name', 'symbol', 'decimals', 'is_active'])]
class Currency extends Model
{
    public const string DEFAULT = 'AOA';

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $attributes = ['is_active' => true, 'is_default' => false, 'decimals' => 2];

    protected function casts(): array
    {
        return ['decimals' => 'integer', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}

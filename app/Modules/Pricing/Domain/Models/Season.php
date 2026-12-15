<?php

namespace App\Modules\Pricing\Domain\Models;

use App\Modules\Organization\Domain\Concerns\BelongsToBranch;
use App\Modules\Pricing\Domain\Concerns\LogsPricingActivity;
use App\Modules\Pricing\Domain\Enums\SeasonMode;
use Database\Factories\SeasonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Época (RF-04). Anual: compara mês-dia e pode atravessar o ano (15/12–05/01).
 *
 * @property int $id
 * @property int $branch_id
 * @property string $name
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property bool $recurs_yearly
 * @property int $priority
 * @property SeasonMode $mode
 * @property int|null $adjustment_bp
 * @property bool $is_active
 */
#[Fillable(['branch_id', 'name', 'starts_on', 'ends_on', 'recurs_yearly', 'priority', 'mode', 'adjustment_bp', 'is_active'])]
#[UseFactory(SeasonFactory::class)]
class Season extends Model
{
    /** @use HasFactory<SeasonFactory> */
    use BelongsToBranch, HasFactory, LogsPricingActivity;

    protected $attributes = ['is_active' => true, 'recurs_yearly' => false, 'priority' => 0];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date', 'ends_on' => 'date', 'recurs_yearly' => 'boolean',
            'priority' => 'integer', 'mode' => SeasonMode::class, 'adjustment_bp' => 'integer', 'is_active' => 'boolean',
        ];
    }

    /** @param  string  $date  Y-m-d */
    public function covers(string $date): bool
    {
        if (! $this->recurs_yearly) {
            return $date >= $this->starts_on->toDateString() && $date <= $this->ends_on->toDateString();
        }

        $md = substr($date, 5);
        $from = $this->starts_on->format('m-d');
        $to = $this->ends_on->format('m-d');

        return $from <= $to ? ($md >= $from && $md <= $to) : ($md >= $from || $md <= $to);
    }
}

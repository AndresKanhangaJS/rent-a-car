<?php

namespace App\Modules\Reservations\Domain\Models;

use App\Modules\Organization\Domain\Concerns\BelongsToBranch;
use App\Modules\Reservations\Domain\Enums\FeeType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Configuração de reservas da delegação (RF-13). Sem linha, valem os valores por defeito.
 *
 * @property int $branch_id
 * @property int $buffer_minutes
 * @property int $pending_hold_minutes
 * @property int $min_advance_minutes
 * @property int $max_advance_days
 * @property int $no_show_after_minutes
 * @property int $free_cancellation_hours
 * @property FeeType $cancellation_fee_type
 * @property int|null $cancellation_fee_bp
 * @property int|null $cancellation_fee_amount
 * @property FeeType $no_show_fee_type
 * @property int|null $no_show_fee_bp
 * @property int|null $no_show_fee_amount
 * @property string $fee_currency
 * @property bool $requires_prepayment_default
 * @property int|null $one_way_extra_id
 */
#[Fillable([
    'branch_id', 'buffer_minutes', 'pending_hold_minutes', 'min_advance_minutes', 'max_advance_days', 'no_show_after_minutes',
    'free_cancellation_hours', 'cancellation_fee_type', 'cancellation_fee_bp', 'cancellation_fee_amount',
    'no_show_fee_type', 'no_show_fee_bp', 'no_show_fee_amount', 'fee_currency', 'requires_prepayment_default', 'one_way_extra_id',
])]
class BranchReservationSettings extends Model
{
    use BelongsToBranch, LogsActivity;

    protected $primaryKey = 'branch_id';

    public $incrementing = false;

    protected $attributes = [
        'buffer_minutes' => 120, 'pending_hold_minutes' => 1440, 'min_advance_minutes' => 0, 'max_advance_days' => 365,
        'no_show_after_minutes' => 120, 'free_cancellation_hours' => 24, 'cancellation_fee_type' => 'none',
        'no_show_fee_type' => 'none', 'fee_currency' => 'AOA', 'requires_prepayment_default' => false,
    ];

    protected function casts(): array
    {
        return [
            'buffer_minutes' => 'integer', 'pending_hold_minutes' => 'integer', 'min_advance_minutes' => 'integer',
            'max_advance_days' => 'integer', 'no_show_after_minutes' => 'integer', 'free_cancellation_hours' => 'integer',
            'cancellation_fee_type' => FeeType::class, 'cancellation_fee_bp' => 'integer', 'cancellation_fee_amount' => 'integer',
            'no_show_fee_type' => FeeType::class, 'no_show_fee_bp' => 'integer', 'no_show_fee_amount' => 'integer',
            'requires_prepayment_default' => 'boolean', 'one_way_extra_id' => 'integer',
        ];
    }

    /** Configuração da delegação ou, sem registo, os valores por defeito. */
    public static function forBranch(int $branchId): self
    {
        return self::query()->withoutGlobalScopes()->find($branchId) ?? new self(['branch_id' => $branchId]);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('reservations')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}

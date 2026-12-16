<?php

namespace App\Modules\Reservations\Domain\Models;

use App\Models\User;
use App\Modules\Organization\Domain\Concerns\BelongsToBranch;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Reservations\Domain\Enums\ReservationStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Reserva (spec Reservas §7). Pertence à delegação de levantamento (RN-01); nunca é eliminada (RN-20).
 * Cliente, condutor, categoria, modelo e viatura são referências por ID a outros módulos (sem relações Eloquent).
 *
 * @property int $id
 * @property int $branch_id
 * @property string $number
 * @property ReservationStatus $status
 * @property int $customer_id
 * @property int|null $driver_id
 * @property int $return_branch_id
 * @property int $category_id
 * @property int|null $model_id
 * @property int|null $vehicle_id
 * @property CarbonImmutable $pickup_at
 * @property CarbonImmutable $return_at
 * @property int $buffer_minutes
 * @property CarbonImmutable $blocks_until
 * @property CarbonImmutable|null $hold_expires_at
 * @property array<int|string, int> $extras
 * @property int $manual_discount_bp
 * @property string|null $discount_reason
 * @property bool $requires_prepayment
 * @property string $currency
 * @property int $subtotal
 * @property int $tax_total
 * @property int $total
 * @property int $deposit_amount
 * @property array<string, mixed> $quote
 * @property int|null $rate_plan_item_id
 * @property CarbonImmutable $quoted_at
 * @property CarbonImmutable|null $confirmed_at
 * @property int|null $confirmed_by
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property string|null $cancel_reason
 * @property bool $expired
 * @property CarbonImmutable|null $no_show_at
 * @property int|null $no_show_by
 * @property int|null $penalty_amount
 * @property string|null $penalty_currency
 * @property string|null $notes
 * @property int $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Branch $branch
 * @property-read Branch $returnBranch
 * @property-read User $creator
 */
#[Fillable([
    'branch_id', 'number', 'status', 'customer_id', 'driver_id', 'return_branch_id', 'category_id', 'model_id', 'vehicle_id',
    'pickup_at', 'return_at', 'buffer_minutes', 'blocks_until', 'hold_expires_at', 'extras', 'manual_discount_bp', 'discount_reason',
    'requires_prepayment', 'currency', 'subtotal', 'tax_total', 'total', 'deposit_amount', 'quote', 'rate_plan_item_id', 'quoted_at',
    'confirmed_at', 'confirmed_by', 'cancelled_at', 'cancelled_by', 'cancel_reason', 'expired', 'no_show_at', 'no_show_by',
    'penalty_amount', 'penalty_currency', 'notes', 'created_by',
])]
class Reservation extends Model
{
    use BelongsToBranch, LogsActivity;

    protected function casts(): array
    {
        return [
            'status' => ReservationStatus::class,
            'pickup_at' => 'datetime', 'return_at' => 'datetime', 'blocks_until' => 'datetime', 'hold_expires_at' => 'datetime',
            'quoted_at' => 'datetime', 'confirmed_at' => 'datetime', 'cancelled_at' => 'datetime', 'no_show_at' => 'datetime',
            'extras' => 'array', 'quote' => 'array',
            'branch_id' => 'integer', 'customer_id' => 'integer', 'driver_id' => 'integer', 'return_branch_id' => 'integer',
            'category_id' => 'integer', 'model_id' => 'integer', 'vehicle_id' => 'integer', 'rate_plan_item_id' => 'integer',
            'buffer_minutes' => 'integer', 'manual_discount_bp' => 'integer', 'requires_prepayment' => 'boolean', 'expired' => 'boolean',
            'subtotal' => 'integer', 'tax_total' => 'integer', 'total' => 'integer', 'deposit_amount' => 'integer',
            'penalty_amount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function returnBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'return_branch_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Reservas que ocupam capacidade agora (RN-03): confirmadas e pendentes dentro do prazo.
     *
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->where('status', ReservationStatus::Confirmed)
            ->orWhere(fn (Builder $p) => $p->where('status', ReservationStatus::Pending)->where('hold_expires_at', '>', now())));
    }

    /**
     * Sobrepõe-se a [início, fim) (intervalos semiabertos).
     *
     * @param  Builder<self>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonInterface $start, CarbonInterface $end): void
    {
        // As colunas estão em UTC; datas noutro fuso seriam formatadas sem conversão.
        $query->where('pickup_at', '<', CarbonImmutable::instance($end)->utc())
            ->where('blocks_until', '>', CarbonImmutable::instance($start)->utc());
    }

    public function isActive(): bool
    {
        return $this->status === ReservationStatus::Confirmed
            || ($this->status === ReservationStatus::Pending && $this->hold_expires_at?->isFuture() === true);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('reservations')
            ->logOnly([
                'status', 'driver_id', 'return_branch_id', 'category_id', 'model_id', 'vehicle_id', 'pickup_at', 'return_at',
                'extras', 'manual_discount_bp', 'discount_reason', 'requires_prepayment', 'currency', 'total', 'deposit_amount',
                'cancel_reason', 'expired', 'penalty_amount', 'penalty_currency', 'notes',
            ])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }
}

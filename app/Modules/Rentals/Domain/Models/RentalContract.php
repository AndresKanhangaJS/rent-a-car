<?php

namespace App\Modules\Rentals\Domain\Models;

use App\Models\User;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Rentals\Domain\Enums\ContractStatus;
use App\Modules\Rentals\Domain\Enums\DepositMethod;
use App\Modules\Rentals\Domain\Scopes\RentalBranchScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Contrato de aluguer (spec Contratos §7). Pertence à delegação de levantamento (RN-01); visível também na de devolução.
 * Cliente, condutores, categoria, modelo e viatura são referências por ID a outros módulos. Nunca é eliminado (RN-15).
 *
 * @property int $id
 * @property int $branch_id
 * @property string $number
 * @property ContractStatus $status
 * @property int|null $reservation_id
 * @property int $customer_id
 * @property int|null $driver_id
 * @property int $return_branch_id
 * @property int $reserved_category_id
 * @property int $category_id
 * @property int|null $model_id
 * @property int|null $vehicle_id
 * @property string|null $upgrade_reason
 * @property array<int|string, int> $extras
 * @property int $manual_discount_bp
 * @property CarbonImmutable $expected_return_at
 * @property CarbonImmutable $original_return_at
 * @property int $buffer_minutes
 * @property CarbonImmutable|null $checked_out_at
 * @property int|null $checked_out_by
 * @property int|null $out_km
 * @property int|null $out_fuel
 * @property int $previous_legs_km
 * @property CarbonImmutable|null $checked_in_at
 * @property int|null $checked_in_by
 * @property string|null $return_time_reason
 * @property int|null $actual_return_branch_id
 * @property int|null $in_km
 * @property int|null $in_fuel
 * @property string|null $currency
 * @property array<string, mixed>|null $quote
 * @property int $deposit_amount
 * @property DepositMethod|null $deposit_method
 * @property string|null $deposit_reference
 * @property array<string, mixed>|null $settlement
 * @property int|null $subtotal
 * @property int|null $tax_total
 * @property int|null $total
 * @property CarbonImmutable|null $closed_at
 * @property int|null $closed_by
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property string|null $cancel_reason
 * @property string|null $notes
 * @property int $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Branch $branch
 * @property-read Branch $returnBranch
 * @property-read Branch|null $actualReturnBranch
 * @property-read User $creator
 */
#[Fillable([
    'branch_id', 'number', 'status', 'reservation_id', 'customer_id', 'driver_id', 'return_branch_id', 'reserved_category_id',
    'category_id', 'model_id', 'vehicle_id', 'upgrade_reason', 'extras', 'manual_discount_bp', 'expected_return_at', 'original_return_at',
    'buffer_minutes', 'checked_out_at', 'checked_out_by', 'out_km', 'out_fuel', 'previous_legs_km', 'checked_in_at', 'checked_in_by', 'return_time_reason',
    'actual_return_branch_id', 'in_km', 'in_fuel', 'currency', 'quote', 'deposit_amount', 'deposit_method', 'deposit_reference',
    'settlement', 'subtotal', 'tax_total', 'total', 'closed_at', 'closed_by', 'cancelled_at', 'cancelled_by', 'cancel_reason',
    'notes', 'created_by',
])]
class RentalContract extends Model
{
    use LogsActivity;

    protected static function booted(): void
    {
        static::addGlobalScope(new RentalBranchScope);

        // RN-15: nunca é eliminado; fechado ou cancelado já não muda (defesa além das Actions).
        static::updating(function (RentalContract $c) {
            $original = $c->getOriginal('status');
            if (in_array($original, [ContractStatus::Closed, ContractStatus::Cancelled], true)) {
                throw new LogicException('Um contrato fechado ou cancelado não pode ser alterado.');
            }
        });
        static::deleting(fn () => throw new LogicException('Os contratos nunca são eliminados.'));
    }

    protected function casts(): array
    {
        return [
            'status' => ContractStatus::class, 'deposit_method' => DepositMethod::class,
            'expected_return_at' => 'datetime', 'original_return_at' => 'datetime', 'checked_out_at' => 'datetime',
            'checked_in_at' => 'datetime', 'closed_at' => 'datetime', 'cancelled_at' => 'datetime',
            'extras' => 'array', 'quote' => 'array', 'settlement' => 'array',
            'branch_id' => 'integer', 'reservation_id' => 'integer', 'customer_id' => 'integer', 'driver_id' => 'integer',
            'return_branch_id' => 'integer', 'reserved_category_id' => 'integer', 'category_id' => 'integer', 'model_id' => 'integer',
            'vehicle_id' => 'integer', 'actual_return_branch_id' => 'integer', 'manual_discount_bp' => 'integer',
            'buffer_minutes' => 'integer', 'out_km' => 'integer', 'out_fuel' => 'integer', 'previous_legs_km' => 'integer',
            'in_km' => 'integer', 'in_fuel' => 'integer', 'deposit_amount' => 'integer',
            'subtotal' => 'integer', 'tax_total' => 'integer', 'total' => 'integer',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function returnBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'return_branch_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function actualReturnBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'actual_return_branch_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<RentalDamage, $this> */
    public function damages(): HasMany
    {
        return $this->hasMany(RentalDamage::class, 'contract_id');
    }

    /** @return HasMany<RentalExtension, $this> */
    public function extensions(): HasMany
    {
        return $this->hasMany(RentalExtension::class, 'contract_id');
    }

    /** @return HasMany<RentalVehicleSwap, $this> */
    public function swaps(): HasMany
    {
        return $this->hasMany(RentalVehicleSwap::class, 'contract_id');
    }

    /** @return HasMany<RentalAdjustment, $this> */
    public function adjustments(): HasMany
    {
        return $this->hasMany(RentalAdjustment::class, 'contract_id');
    }

    /** @return HasMany<RentalChecklistMark, $this> */
    public function checklist(): HasMany
    {
        return $this->hasMany(RentalChecklistMark::class, 'contract_id');
    }

    /** @return HasMany<RentalAdditionalDriver, $this> */
    public function additionalDrivers(): HasMany
    {
        return $this->hasMany(RentalAdditionalDriver::class, 'contract_id');
    }

    /**
     * Extras como extra_id => quantidade (o JSON devolve chaves em texto).
     *
     * @return array<int, int>
     */
    public function extrasMap(): array
    {
        $result = [];
        foreach ($this->extras as $id => $qty) {
            $result[(int) $id] = (int) $qty;
        }

        return $result;
    }

    /** Em curso e com a devolução prevista já passada (C15). */
    public function isLate(): bool
    {
        return $this->status === ContractStatus::Active && $this->expected_return_at->isPast();
    }

    public function isOneWay(): bool
    {
        return $this->return_branch_id !== $this->branch_id;
    }

    /** Km percorridos em todas as viaturas do contrato (C6). */
    public function kmDriven(): int
    {
        return $this->previous_legs_km + max(0, (int) $this->in_km - (int) $this->out_km);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('rentals')
            ->logOnly([
                'status', 'driver_id', 'return_branch_id', 'category_id', 'model_id', 'vehicle_id', 'upgrade_reason', 'extras',
                'expected_return_at', 'checked_out_at', 'out_km', 'out_fuel', 'checked_in_at', 'actual_return_branch_id', 'in_km',
                'in_fuel', 'deposit_amount', 'deposit_method', 'total', 'cancel_reason', 'notes',
            ])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }
}

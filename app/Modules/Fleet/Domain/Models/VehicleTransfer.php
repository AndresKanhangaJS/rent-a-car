<?php

namespace App\Modules\Fleet\Domain\Models;

use App\Models\User;
use App\Modules\Fleet\Domain\Enums\FuelLevel;
use App\Modules\Fleet\Domain\Enums\TransferStatus;
use App\Modules\Fleet\Domain\Scopes\TransferBranchScope;
use App\Modules\Organization\Domain\Models\Branch;
use Database\Factories\VehicleTransferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Transferência entre delegações (RN-06, RN-07). Visível à origem e ao destino (TransferBranchScope).
 *
 * @property int $id
 * @property int $vehicle_id
 * @property int $from_branch_id
 * @property int $to_branch_id
 * @property TransferStatus $status
 * @property Carbon|null $expected_on
 * @property string|null $notes
 * @property int|null $requested_by
 * @property Carbon $requested_at
 * @property int|null $dispatched_by
 * @property Carbon|null $dispatched_at
 * @property int|null $dispatch_km
 * @property FuelLevel|null $dispatch_fuel
 * @property string|null $driver_name
 * @property int|null $received_by
 * @property Carbon|null $received_at
 * @property int|null $receive_km
 * @property FuelLevel|null $receive_fuel
 * @property int|null $cancelled_by
 * @property Carbon|null $cancelled_at
 * @property-read Vehicle $vehicle
 * @property-read Branch $fromBranch
 * @property-read Branch $toBranch
 */
#[Fillable([
    'vehicle_id', 'from_branch_id', 'to_branch_id', 'status', 'expected_on', 'notes', 'requested_by', 'requested_at',
    'dispatched_by', 'dispatched_at', 'dispatch_km', 'dispatch_fuel', 'driver_name',
    'received_by', 'received_at', 'receive_km', 'receive_fuel', 'cancelled_by', 'cancelled_at',
])]
#[ScopedBy(TransferBranchScope::class)]
#[UseFactory(VehicleTransferFactory::class)]
class VehicleTransfer extends Model
{
    /** @use HasFactory<VehicleTransferFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => TransferStatus::class,
            'expected_on' => 'date',
            'requested_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'received_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'dispatch_fuel' => FuelLevel::class,
            'receive_fuel' => FuelLevel::class,
            'dispatch_km' => 'integer',
            'receive_km' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}

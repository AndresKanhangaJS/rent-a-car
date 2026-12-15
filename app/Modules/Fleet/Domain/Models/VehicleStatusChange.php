<?php

namespace App\Modules\Fleet\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Histórico imutável de estados (RN-10).
 *
 * @property int $id
 * @property int $vehicle_id
 * @property int|null $from_status_id
 * @property int $to_status_id
 * @property string|null $reason
 * @property int|null $changed_by
 * @property Carbon $created_at
 * @property-read VehicleStatus|null $fromStatus
 * @property-read VehicleStatus $toStatus
 * @property-read User|null $author
 */
#[Fillable(['vehicle_id', 'branch_id', 'from_status_id', 'to_status_id', 'reason', 'changed_by'])]
class VehicleStatusChange extends Model
{
    public const ?string UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('O histórico de estados é imutável.'));
        static::deleting(fn () => throw new LogicException('O histórico de estados é imutável.'));
    }

    /**
     * @return BelongsTo<VehicleStatus, $this>
     */
    public function fromStatus(): BelongsTo
    {
        return $this->belongsTo(VehicleStatus::class, 'from_status_id');
    }

    /**
     * @return BelongsTo<VehicleStatus, $this>
     */
    public function toStatus(): BelongsTo
    {
        return $this->belongsTo(VehicleStatus::class, 'to_status_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}

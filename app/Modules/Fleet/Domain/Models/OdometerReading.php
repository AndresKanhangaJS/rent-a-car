<?php

namespace App\Modules\Fleet\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Histórico imutável de quilometragem (RN-05, RN-10).
 *
 * @property int $id
 * @property int $vehicle_id
 * @property int $km
 * @property string $source
 * @property int|null $recorded_by
 * @property Carbon $created_at
 * @property-read User|null $author
 */
#[Fillable(['vehicle_id', 'branch_id', 'km', 'source', 'recorded_by'])]
class OdometerReading extends Model
{
    public const ?string UPDATED_AT = null;

    protected $table = 'vehicle_odometer_readings';

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('O histórico de quilometragem é imutável.'));
        static::deleting(fn () => throw new LogicException('O histórico de quilometragem é imutável.'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}

<?php

namespace App\Modules\Fleet\Domain\Models;

use App\Modules\Fleet\Domain\Enums\StatusKind;
use App\Modules\Fleet\Domain\Enums\SystemStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Estado operacional (D2). Estados de sistema têm código fixo; os de indisponibilidade são configuráveis.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property StatusKind $kind
 * @property string $colour
 * @property bool $requires_reason
 * @property bool $is_active
 * @property int $sort_order
 */
#[Fillable(['code', 'name', 'kind', 'colour', 'requires_reason', 'is_active', 'sort_order'])]
class VehicleStatus extends Model
{
    use LogsActivity;

    public const array COLOURS = ['success', 'warning', 'danger', 'info', 'neutral'];

    protected function casts(): array
    {
        return [
            'kind' => StatusKind::class,
            'requires_reason' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Vehicle, $this>
     */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'status_id');
    }

    public static function system(SystemStatus $status): self
    {
        return self::query()->where('code', $status->value)->firstOrFail();
    }

    public function isSystem(SystemStatus $status): bool
    {
        return $this->code === $status->value;
    }

    public function isUnavailable(): bool
    {
        return $this->kind === StatusKind::Unavailable;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('fleet')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}

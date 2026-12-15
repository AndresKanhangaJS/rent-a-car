<?php

namespace App\Modules\Fleet\Domain\Models;

use Database\Factories\VehicleModelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Modelo de viatura (catálogo controlado — D7).
 *
 * @property int $id
 * @property int $make_id
 * @property string $name
 * @property bool $is_active
 * @property-read VehicleMake $make
 */
#[Fillable(['make_id', 'name', 'is_active'])]
#[UseFactory(VehicleModelFactory::class)]
class VehicleModel extends Model
{
    /** @use HasFactory<VehicleModelFactory> */
    use HasFactory, LogsActivity;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<VehicleMake, $this>
     */
    public function make(): BelongsTo
    {
        return $this->belongsTo(VehicleMake::class, 'make_id');
    }

    public function fullName(): string
    {
        return $this->make->name.' '.$this->name;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('fleet')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}

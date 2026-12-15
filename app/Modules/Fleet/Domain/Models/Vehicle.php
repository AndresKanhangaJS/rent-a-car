<?php

namespace App\Modules\Fleet\Domain\Models;

use App\Modules\Fleet\Domain\Enums\FuelType;
use App\Modules\Fleet\Domain\Enums\Ownership;
use App\Modules\Fleet\Domain\Enums\Transmission;
use App\Modules\Organization\Domain\Concerns\BelongsToBranch;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Viatura. Pertence a uma delegação (RN-01); nunca é eliminada (RN-03). `branch_id`, `status_id` e
 * `odometer_km` só mudam pelas Actions (transferência, mudança de estado, registo de km).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $category_id
 * @property int $model_id
 * @property int $status_id
 * @property string $plate
 * @property string $plate_country
 * @property string $plate_normalized
 * @property string $vin
 * @property int $year
 * @property string $colour
 * @property FuelType $fuel_type
 * @property Transmission $transmission
 * @property int $seats
 * @property int $odometer_km
 * @property Ownership $ownership
 * @property string|null $lessor
 * @property Carbon|null $retired_on
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read VehicleCategory $category
 * @property-read VehicleModel $model
 * @property-read VehicleStatus $status
 */
#[Fillable([
    'branch_id', 'category_id', 'model_id', 'status_id', 'plate', 'plate_country', 'plate_normalized', 'vin',
    'year', 'colour', 'fuel_type', 'transmission', 'seats', 'odometer_km', 'ownership', 'lessor', 'notes',
])]
#[UseFactory(VehicleFactory::class)]
class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use BelongsToBranch, HasFactory, LogsActivity;

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'seats' => 'integer',
            'odometer_km' => 'integer',
            'fuel_type' => FuelType::class,
            'transmission' => Transmission::class,
            'ownership' => Ownership::class,
            'retired_on' => 'date',
        ];
    }

    public static function normalizePlate(string $plate): string
    {
        return (string) preg_replace('/[\s-]+/', '', mb_strtoupper(trim($plate)));
    }

    /**
     * @return BelongsTo<VehicleCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(VehicleCategory::class);
    }

    /**
     * @return BelongsTo<VehicleModel, $this>
     */
    public function model(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class);
    }

    /**
     * @return BelongsTo<VehicleStatus, $this>
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(VehicleStatus::class);
    }

    /**
     * @return HasMany<VehicleStatusChange, $this>
     */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(VehicleStatusChange::class);
    }

    /**
     * @return HasMany<OdometerReading, $this>
     */
    public function odometerReadings(): HasMany
    {
        return $this->hasMany(OdometerReading::class);
    }

    /**
     * @return HasMany<VehicleTransfer, $this>
     */
    public function transfers(): HasMany
    {
        return $this->hasMany(VehicleTransfer::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('fleet')
            ->logOnly(['plate', 'plate_country', 'vin', 'category_id', 'model_id', 'year', 'colour', 'fuel_type', 'transmission', 'seats', 'ownership', 'lessor', 'notes'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}

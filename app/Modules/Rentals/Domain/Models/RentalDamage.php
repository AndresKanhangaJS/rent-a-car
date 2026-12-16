<?php

namespace App\Modules\Rentals\Domain\Models;

use App\Modules\Organization\Domain\Concerns\BelongsToBranch;
use App\Modules\Rentals\Domain\Enums\DamageSeverity;
use App\Modules\Rentals\Domain\Enums\DamageStatus;
use App\Modules\Rentals\Domain\Enums\DamageType;
use App\Modules\Rentals\Domain\Enums\DamageZone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Dano registado na entrega (stage out) ou na devolução (stage in), C3.
 *
 * @property int $id
 * @property int $contract_id
 * @property int $branch_id
 * @property int $vehicle_id
 * @property string $stage
 * @property DamageZone $zone
 * @property DamageType $type
 * @property DamageSeverity $severity
 * @property string|null $description
 * @property int|null $amount
 * @property DamageStatus $status
 * @property int|null $assessed_by
 * @property CarbonImmutable|null $assessed_at
 * @property int $created_by
 */
#[Fillable(['contract_id', 'branch_id', 'vehicle_id', 'stage', 'zone', 'type', 'severity', 'description', 'amount', 'status', 'assessed_by', 'assessed_at', 'created_by'])]
class RentalDamage extends Model
{
    use BelongsToBranch, LogsActivity;

    protected function casts(): array
    {
        return [
            'zone' => DamageZone::class, 'type' => DamageType::class, 'severity' => DamageSeverity::class, 'status' => DamageStatus::class,
            'amount' => 'integer', 'assessed_at' => 'datetime', 'contract_id' => 'integer', 'vehicle_id' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('rentals')->logOnly(['status', 'amount', 'description'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}

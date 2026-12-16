<?php

namespace App\Modules\Rentals\Domain\Models;

use App\Modules\Organization\Domain\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Configuração de contratos da delegação (RF-13): estado por defeito depois do check-in (C12) e moeda do combustível (C1).
 *
 * @property int $branch_id
 * @property int|null $default_return_status_id
 * @property string $fuel_currency
 */
#[Fillable(['branch_id', 'default_return_status_id', 'fuel_currency'])]
class BranchRentalSettings extends Model
{
    use BelongsToBranch, LogsActivity;

    protected $primaryKey = 'branch_id';

    public $incrementing = false;

    protected $attributes = ['fuel_currency' => 'AOA'];

    protected function casts(): array
    {
        return ['default_return_status_id' => 'integer'];
    }

    public static function forBranch(int $branchId): self
    {
        return self::query()->withoutGlobalScopes()->find($branchId) ?? new self(['branch_id' => $branchId]);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('rentals')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}

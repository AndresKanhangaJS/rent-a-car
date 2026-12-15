<?php

namespace App\Modules\Pricing\Domain\Models;

use App\Modules\Organization\Domain\Concerns\BelongsToBranch;
use App\Modules\Pricing\Domain\Concerns\LogsPricingActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Configuração de preços da delegação (RF-09). Também serve de linha de bloqueio por delegação (RN-05).
 *
 * @property int $branch_id
 * @property int $grace_minutes
 */
#[Fillable(['branch_id', 'grace_minutes'])]
class BranchPricingSettings extends Model
{
    use BelongsToBranch, LogsPricingActivity;

    protected $primaryKey = 'branch_id';

    public $incrementing = false;

    protected $attributes = ['grace_minutes' => 0];

    protected function casts(): array
    {
        return ['grace_minutes' => 'integer'];
    }
}

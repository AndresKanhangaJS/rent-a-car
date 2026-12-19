<?php

namespace App\Modules\Billing\Domain\Models;

use App\Modules\Billing\Domain\Enums\SourceType;
use App\Modules\Organization\Domain\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * «A facturar manualmente» (RF-16): o que não foi possível emitir automaticamente, com a causa.
 *
 * @property int $id
 * @property SourceType $source_type
 * @property int $source_id
 * @property int $branch_id
 * @property string $reference
 * @property string $reason
 * @property CarbonImmutable|null $resolved_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Table('billing_pending_documents')]
#[Fillable(['source_type', 'source_id', 'branch_id', 'reference', 'reason', 'resolved_at'])]
class PendingDocument extends Model
{
    use BelongsToBranch;

    protected function casts(): array
    {
        return ['source_type' => SourceType::class, 'source_id' => 'integer', 'branch_id' => 'integer', 'resolved_at' => 'immutable_datetime'];
    }
}

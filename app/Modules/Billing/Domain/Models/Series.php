<?php

namespace App\Modules\Billing\Domain\Models;

use App\Modules\Billing\Domain\Enums\DocumentType;
use App\Modules\Billing\Domain\Enums\Environment;
use App\Modules\Billing\Domain\Enums\SeriesStatus;
use App\Modules\Organization\Domain\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Série por delegação, tipo e ano (F7, RN-02). `last_*` só mudam na emissão, com a linha bloqueada.
 *
 * @property int $id
 * @property int $branch_id
 * @property DocumentType $document_type
 * @property string $code
 * @property int $year
 * @property Environment $environment
 * @property SeriesStatus $status
 * @property int $last_number
 * @property string|null $last_hash
 * @property CarbonImmutable|null $last_issued_at
 * @property string|null $agt_reference
 * @property int $created_by
 * @property CarbonImmutable|null $approved_at
 */
#[Table('billing_series')]
#[Fillable(['branch_id', 'document_type', 'code', 'year', 'environment', 'status', 'last_number', 'last_hash', 'last_issued_at', 'agt_reference', 'created_by', 'approved_at'])]
class Series extends Model
{
    use BelongsToBranch;
    use LogsActivity;

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('As séries nunca são eliminadas.'));
    }

    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class, 'environment' => Environment::class, 'status' => SeriesStatus::class,
            'branch_id' => 'integer', 'year' => 'integer', 'last_number' => 'integer', 'created_by' => 'integer',
            'last_issued_at' => 'immutable_datetime', 'approved_at' => 'immutable_datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('billing')->logOnly(['code', 'status', 'agt_reference'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}

<?php

namespace App\Modules\Rentals\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Configuração da sede (C13): condições gerais do contrato. Linha única.
 *
 * @property int $id
 * @property string|null $terms_text
 */
#[Fillable(['terms_text'])]
class RentalSettings extends Model
{
    use LogsActivity;

    public static function current(): self
    {
        return self::query()->first() ?? new self;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('rentals')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}

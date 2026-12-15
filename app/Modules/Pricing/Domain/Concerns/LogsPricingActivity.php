<?php

namespace App\Modules\Pricing\Domain\Concerns;

use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/** RF-12: histórico auditado de todas as alterações de preços. */
trait LogsPricingActivity
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('pricing')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}

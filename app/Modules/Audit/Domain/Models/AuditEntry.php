<?php

namespace App\Modules\Audit\Domain\Models;

use Illuminate\Support\Facades\App;
use LogicException;
use Spatie\Activitylog\Models\Activity;

/**
 * Registo de auditoria imutável (D6): a aplicação nunca altera nem elimina entradas.
 *
 * @property string|null $ip_address
 * @property string|null $user_agent
 */
class AuditEntry extends Activity
{
    protected static function booted(): void
    {
        static::creating(function (self $entry) {
            if (! App::runningInConsole() || App::runningUnitTests()) {
                $request = request();
                $entry->ip_address ??= $request->ip();
                $entry->user_agent ??= mb_substr((string) $request->userAgent(), 0, 255) ?: null;
            }
        });

        static::updating(fn () => throw new LogicException('Registos de auditoria são imutáveis.'));
        static::deleting(fn () => throw new LogicException('Registos de auditoria não podem ser eliminados.'));
    }
}

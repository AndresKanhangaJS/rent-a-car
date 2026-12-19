<?php

namespace App\Modules\Billing\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

enum DocumentStatus: string
{
    use HasOptions;

    case Issued = 'issued';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Issued => 'Emitido',
            self::Cancelled => 'Anulado',
        };
    }
}

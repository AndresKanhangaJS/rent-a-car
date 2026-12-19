<?php

namespace App\Modules\Billing\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

enum SeriesStatus: string
{
    use HasOptions;

    case Requested = 'requested';
    case Active = 'active';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Pedida à AGT',
            self::Active => 'Activa',
            self::Closed => 'Encerrada',
        };
    }
}

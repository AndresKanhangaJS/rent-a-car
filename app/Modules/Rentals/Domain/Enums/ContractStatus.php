<?php

namespace App\Modules\Rentals\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Spec Contratos §6. */
enum ContractStatus: string
{
    use HasOptions;

    case Open = 'open';
    case Active = 'active';
    case Returned = 'returned';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Aberto',
            self::Active => 'Em curso',
            self::Returned => 'Devolvido',
            self::Closed => 'Fechado',
            self::Cancelled => 'Cancelado',
        };
    }
}

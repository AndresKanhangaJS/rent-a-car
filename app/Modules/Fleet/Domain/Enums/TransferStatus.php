<?php

namespace App\Modules\Fleet\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

enum TransferStatus: string
{
    use HasOptions;

    case Requested = 'requested';
    case InTransit = 'in_transit';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Pedida',
            self::InTransit => 'Em trânsito',
            self::Completed => 'Concluída',
            self::Cancelled => 'Cancelada',
        };
    }

    public function isActive(): bool
    {
        return $this === self::Requested || $this === self::InTransit;
    }
}

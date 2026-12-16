<?php

namespace App\Modules\Reservations\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Spec Reservas R4 / §6. */
enum ReservationStatus: string
{
    use HasOptions;

    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';
    case Converted = 'converted';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendente',
            self::Confirmed => 'Confirmada',
            self::Cancelled => 'Cancelada',
            self::NoShow => 'Não compareceu',
            self::Converted => 'Convertida em contrato',
        };
    }

    /** Pode ser alterada, confirmada ou cancelada (RN-20). */
    public function isOpen(): bool
    {
        return $this === self::Pending || $this === self::Confirmed;
    }
}

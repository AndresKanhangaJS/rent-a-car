<?php

namespace App\Modules\Payments\Domain\Enums;

/** Documento a que a conta se refere. `penalty` só existe quando a penalização é noutra moeda (Y5, Y7). */
enum AccountKind: string
{
    case Contract = 'contract';
    case Reservation = 'reservation';
    case Penalty = 'penalty';

    public function label(): string
    {
        return match ($this) {
            self::Contract => 'Contrato',
            self::Reservation => 'Reserva',
            self::Penalty => 'Penalização de reserva',
        };
    }
}

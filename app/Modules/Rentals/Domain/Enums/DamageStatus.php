<?php

namespace App\Modules\Rentals\Domain\Enums;

/** Existente na entrega (recorded), novo por avaliar (pending) ou avaliado com valor (assessed). */
enum DamageStatus: string
{
    case Recorded = 'recorded';
    case Pending = 'pending';
    case Assessed = 'assessed';

    public function label(): string
    {
        return match ($this) {
            self::Recorded => 'Existente na entrega',
            self::Pending => 'Por avaliar',
            self::Assessed => 'Avaliado',
        };
    }
}

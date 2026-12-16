<?php

namespace App\Modules\Rentals\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Ajustes manuais no fecho (C9). Todos reduzem o total, excepto «Outro encargo». */
enum AdjustmentKind: string
{
    use HasOptions;

    case FuelWaiver = 'fuel_waiver';
    case EarlyReturn = 'early_return';
    case Commercial = 'commercial';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::FuelWaiver => 'Isenção de combustível',
            self::EarlyReturn => 'Redução por devolução antecipada',
            self::Commercial => 'Desconto comercial',
            self::Other => 'Outro encargo',
        };
    }

    public function isReduction(): bool
    {
        return $this !== self::Other;
    }
}

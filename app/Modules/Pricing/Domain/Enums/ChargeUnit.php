<?php

namespace App\Modules\Pricing\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Spec Preços P6: unidade de cobrança de um extra. */
enum ChargeUnit: string
{
    use HasOptions;

    case Rental = 'rental';
    case Day = 'day';
    case Hour = 'hour';

    public function label(): string
    {
        return match ($this) {
            self::Rental => 'Por aluguer',
            self::Day => 'Por dia',
            self::Hour => 'Por hora',
        };
    }
}

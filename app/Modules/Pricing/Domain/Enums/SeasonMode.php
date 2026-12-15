<?php

namespace App\Modules\Pricing\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Spec Preços RF-04: época com ajuste percentual ou preços próprios. */
enum SeasonMode: string
{
    use HasOptions;

    case Percent = 'percent';
    case OwnPrices = 'own_prices';

    public function label(): string
    {
        return match ($this) {
            self::Percent => 'Ajuste percentual',
            self::OwnPrices => 'Preços próprios',
        };
    }
}

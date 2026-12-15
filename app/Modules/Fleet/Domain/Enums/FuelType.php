<?php

namespace App\Modules\Fleet\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

enum FuelType: string
{
    use HasOptions;

    case Petrol = 'petrol';
    case Diesel = 'diesel';
    case Hybrid = 'hybrid';
    case Electric = 'electric';
    case Lpg = 'lpg';

    public function label(): string
    {
        return match ($this) {
            self::Petrol => 'Gasolina',
            self::Diesel => 'Gasóleo',
            self::Hybrid => 'Híbrido',
            self::Electric => 'Eléctrico',
            self::Lpg => 'GPL',
        };
    }
}

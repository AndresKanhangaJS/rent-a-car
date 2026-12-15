<?php

namespace App\Modules\Fleet\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Nível de combustível em quartos (0 = vazio … 4 = cheio). */
enum FuelLevel: int
{
    use HasOptions;

    case Empty = 0;
    case Quarter = 1;
    case Half = 2;
    case ThreeQuarters = 3;
    case Full = 4;

    public function label(): string
    {
        return match ($this) {
            self::Empty => 'Vazio',
            self::Quarter => '¼',
            self::Half => '½',
            self::ThreeQuarters => '¾',
            self::Full => 'Cheio',
        };
    }
}

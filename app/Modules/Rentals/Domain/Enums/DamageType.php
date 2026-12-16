<?php

namespace App\Modules\Rentals\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Tipo de dano (C3, lista fixa). */
enum DamageType: string
{
    use HasOptions;

    case Scratch = 'scratch';
    case Dent = 'dent';
    case Broken = 'broken';
    case Stain = 'stain';
    case Missing = 'missing';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Scratch => 'Risco',
            self::Dent => 'Amolgadela',
            self::Broken => 'Partido',
            self::Stain => 'Mancha ou queimadura',
            self::Missing => 'Peça em falta',
            self::Other => 'Outro',
        };
    }
}

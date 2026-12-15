<?php

namespace App\Modules\Fleet\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** D9: própria ou leasing (sem gestão do contrato de leasing). */
enum Ownership: string
{
    use HasOptions;

    case Owned = 'owned';
    case Leased = 'leased';

    public function label(): string
    {
        return match ($this) {
            self::Owned => 'Própria',
            self::Leased => 'Leasing',
        };
    }
}

<?php

namespace App\Modules\Fleet\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

enum Transmission: string
{
    use HasOptions;

    case Manual = 'manual';
    case Automatic = 'automatic';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Manual',
            self::Automatic => 'Automática',
        };
    }
}

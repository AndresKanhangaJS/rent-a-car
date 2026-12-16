<?php

namespace App\Modules\Rentals\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

enum DamageSeverity: string
{
    use HasOptions;

    case Minor = 'minor';
    case Medium = 'medium';
    case Severe = 'severe';

    public function label(): string
    {
        return match ($this) {
            self::Minor => 'Ligeira',
            self::Medium => 'Média',
            self::Severe => 'Grave',
        };
    }
}

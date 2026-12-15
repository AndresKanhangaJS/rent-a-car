<?php

namespace App\Modules\Pricing\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Spec Preços P2/P12: unidade de um escalão. */
enum RateUnit: string
{
    use HasOptions;

    case Hour = 'hour';
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';

    public function label(): string
    {
        return match ($this) {
            self::Hour => 'Hora',
            self::Day => 'Dia',
            self::Week => 'Semana',
            self::Month => 'Mês',
        };
    }

    /** Dias a que equivale uma unidade (P12: semana ÷ 7, mês ÷ 30); hora = 0. */
    public function days(): int
    {
        return match ($this) {
            self::Hour => 0,
            self::Day => 1,
            self::Week => 7,
            self::Month => 30,
        };
    }
}

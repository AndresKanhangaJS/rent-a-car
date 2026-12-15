<?php

namespace App\Modules\Reservations\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Spec Reservas R6: tipo de penalização de cancelamento ou de não comparência. */
enum FeeType: string
{
    use HasOptions;

    case None = 'none';
    case Percent = 'percent';
    case Fixed = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Sem penalização',
            self::Percent => 'Percentagem do total',
            self::Fixed => 'Valor fixo',
        };
    }
}

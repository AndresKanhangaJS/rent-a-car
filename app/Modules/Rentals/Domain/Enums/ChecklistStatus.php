<?php

namespace App\Modules\Rentals\Domain\Enums;

/** C27: item em falta cobrado no valor de referência ou abaixo (accepted), acima ou sem referência (pending), avaliado pelo gestor (assessed). */
enum ChecklistStatus: string
{
    case Accepted = 'accepted';
    case Pending = 'pending';
    case Assessed = 'assessed';

    public function label(): string
    {
        return match ($this) {
            self::Accepted => 'Valor de referência',
            self::Pending => 'Por avaliar',
            self::Assessed => 'Avaliado',
        };
    }

    public function charged(): bool
    {
        return $this !== self::Pending;
    }
}

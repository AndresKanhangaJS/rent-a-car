<?php

namespace App\Modules\Payments\Domain\Enums;

/** Spec Pagamentos §6: `valid` → `voided` (Y9). */
enum EntryStatus: string
{
    case Valid = 'valid';
    case Voided = 'voided';

    public function label(): string
    {
        return $this === self::Valid ? 'Válido' : 'Anulado';
    }
}

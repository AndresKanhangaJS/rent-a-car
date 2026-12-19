<?php

namespace App\Modules\Billing\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Tipos de documento do incremento A (F4, F5). Códigos SAF-T (AO) `[validar]`. */
enum DocumentType: string
{
    use HasOptions;

    case Invoice = 'FT';
    case Receipt = 'RC';
    case CreditNote = 'NC';

    public function label(): string
    {
        return match ($this) {
            self::Invoice => 'Factura',
            self::Receipt => 'Recibo',
            self::CreditNote => 'Nota de crédito',
        };
    }
}

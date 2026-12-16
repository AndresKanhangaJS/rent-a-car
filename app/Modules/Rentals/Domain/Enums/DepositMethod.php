<?php

namespace App\Modules\Rentals\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Forma da caução (C10). Só registo: o movimento financeiro fica para Payments. */
enum DepositMethod: string
{
    use HasOptions;

    case Cash = 'cash';
    case Card = 'card';
    case Transfer = 'transfer';
    case Cheque = 'cheque';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Numerário',
            self::Card => 'Cartão',
            self::Transfer => 'Transferência',
            self::Cheque => 'Cheque',
        };
    }
}

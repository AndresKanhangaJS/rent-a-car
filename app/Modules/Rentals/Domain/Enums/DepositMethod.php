<?php

namespace App\Modules\Rentals\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Forma da caução (C10). Só registo: o movimento financeiro fica para Payments. */
enum DepositMethod: string
{
    use HasOptions;

    case Cash = 'cash';
    case Card = 'card';
    case CardPreauth = 'card_preauth';
    case Transfer = 'transfer';
    case MulticaixaExpress = 'multicaixa_express';
    case Cheque = 'cheque';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Numerário',
            self::Card => 'Cartão (TPA)',
            self::CardPreauth => 'Cartão (pré-autorização)',
            self::Transfer => 'Transferência',
            self::MulticaixaExpress => 'Multicaixa Express',
            self::Cheque => 'Cheque',
        };
    }
}

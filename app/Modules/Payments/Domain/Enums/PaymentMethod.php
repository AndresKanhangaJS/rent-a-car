<?php

namespace App\Modules\Payments\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Spec Pagamentos Y6. Os valores coincidem com as formas de caução do contrato (Rentals DepositMethod). */
enum PaymentMethod: string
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

    /** RN-09. */
    public function needsReference(): bool
    {
        return $this !== self::Cash;
    }

    /** Y6: a pré-autorização só serve para a caução. */
    public function allowedFor(EntryType $type): bool
    {
        return $this !== self::CardPreauth || $type === EntryType::DepositIn || $type === EntryType::DepositOut;
    }
}

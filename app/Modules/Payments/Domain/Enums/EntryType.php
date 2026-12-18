<?php

namespace App\Modules\Payments\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Spec Pagamentos RN-02. */
enum EntryType: string
{
    use HasOptions;

    case Payment = 'payment';
    case Refund = 'refund';
    case DepositIn = 'deposit_in';
    case DepositOut = 'deposit_out';
    case DepositApplied = 'deposit_applied';

    public function label(): string
    {
        return match ($this) {
            self::Payment => 'Pagamento',
            self::Refund => 'Reembolso',
            self::DepositIn => 'Caução recebida',
            self::DepositOut => 'Caução devolvida',
            self::DepositApplied => 'Caução utilizada',
        };
    }

    /** Sinal na caixa: entra (+1), sai (-1) ou não movimenta dinheiro (0, caução utilizada). */
    public function cashSign(): int
    {
        return match ($this) {
            self::Payment, self::DepositIn => 1,
            self::Refund, self::DepositOut => -1,
            self::DepositApplied => 0,
        };
    }

    public function isDeposit(): bool
    {
        return in_array($this, [self::DepositIn, self::DepositOut, self::DepositApplied], true);
    }
}

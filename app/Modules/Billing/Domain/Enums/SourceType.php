<?php

namespace App\Modules\Billing\Domain\Enums;

/** Origem do documento ou do pendente. */
enum SourceType: string
{
    case Contract = 'contract';
    case Penalty = 'penalty';
    case PaymentEntry = 'payment_entry';
    case Document = 'document';

    public function label(): string
    {
        return match ($this) {
            self::Contract => 'Contrato',
            self::Penalty => 'Penalização de reserva',
            self::PaymentEntry => 'Pagamento',
            self::Document => 'Documento',
        };
    }
}

<?php

namespace App\Modules\Payments\Application\Events;

use App\Modules\Payments\Domain\Models\PaymentAccount;
use App\Modules\Payments\Domain\Models\PaymentEntry;

/**
 * Movimento gravado, despachado dentro da transacção com a conta bloqueada. Quem ouve (Billing, recibos) grava na mesma
 * transacção e um erro desfaz o movimento. Ordem de bloqueio a seguir: série do Billing (ADR 003).
 */
final readonly class PaymentEntryRecorded
{
    public function __construct(
        public int $entryId,
        public string $number,
        public string $type,
        public int $amount,
        public string $currency,
        public int $branchId,
        public int $accountId,
        public ?int $contractId,
        public int $userId,
    ) {}

    public static function for(PaymentEntry $e, PaymentAccount $a): self
    {
        return new self($e->id, $e->number, $e->type->value, $e->amount, $e->currency, $e->branch_id, $a->id, $a->contract_id, $e->created_by);
    }
}

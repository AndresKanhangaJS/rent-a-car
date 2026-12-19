<?php

namespace App\Modules\Payments\Application\Events;

/** Movimento anulado no próprio dia (Y9), dentro da transacção: o Billing anula os recibos dele (Facturação RN-08). */
final readonly class PaymentEntryVoided
{
    public function __construct(
        public int $entryId,
        public string $number,
        public string $reason,
        public int $userId,
    ) {}
}

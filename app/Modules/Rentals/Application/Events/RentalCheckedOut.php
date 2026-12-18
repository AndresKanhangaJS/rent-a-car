<?php

namespace App\Modules\Rentals\Application\Events;

/**
 * Viatura entregue com a caução registada (Contratos C10). Despachado dentro da transacção do check-out, depois de
 * `RentalAmountDue`: quem ouve (Payments, Y2) grava na mesma transacção e um erro desfaz o check-out.
 */
final readonly class RentalCheckedOut
{
    public function __construct(
        public int $contractId,
        public int $depositAmount,
        public ?string $depositMethod,
        public ?string $depositReference,
        public int $userId,
    ) {}
}

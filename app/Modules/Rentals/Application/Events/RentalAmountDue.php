<?php

namespace App\Modules\Rentals\Application\Events;

use App\Modules\Rentals\Domain\Enums\ContractStatus;
use App\Modules\Rentals\Domain\Models\RentalContract;

/**
 * Valor devido do contrato, despachado dentro da transacção sempre que muda: no check-out e no prolongamento é o total
 * previsto da cotação; no check-in e na avaliação é o total apurado; no fecho fica `$final`. `$reservationId` é a reserva
 * de origem: os pagamentos dela passam a contar no contrato (Pagamentos Y4).
 */
final readonly class RentalAmountDue
{
    public function __construct(
        public int $contractId,
        public int $branchId,
        public int $returnBranchId,
        public int $customerId,
        public ?int $reservationId,
        public string $number,
        public string $currency,
        public int $amount,
        public bool $final,
    ) {}

    public static function for(RentalContract $c): self
    {
        $settled = $c->status === ContractStatus::Returned || $c->status === ContractStatus::Closed;

        return new self(
            $c->id, $c->branch_id, (int) ($c->actual_return_branch_id ?? $c->return_branch_id), $c->customer_id, $c->reservation_id,
            $c->number, (string) $c->currency, $settled ? (int) $c->total : (int) (((array) $c->quote)['total'] ?? 0),
            $c->status === ContractStatus::Closed,
        );
    }
}

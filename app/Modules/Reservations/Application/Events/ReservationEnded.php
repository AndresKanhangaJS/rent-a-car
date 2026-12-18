<?php

namespace App\Modules\Reservations\Application\Events;

use App\Modules\Reservations\Domain\Models\Reservation;

/**
 * Reserva cancelada, expirada ou não comparência (RN-15 a RN-17): a penalização (zero se não houver) passa a valor
 * devido do cliente (Pagamentos Y5). Despachado dentro da transacção.
 */
final readonly class ReservationEnded
{
    public function __construct(
        public int $reservationId,
        public int $branchId,
        public int $customerId,
        public string $number,
        public string $currency,
        public int $penalty,
        public string $penaltyCurrency,
    ) {}

    public static function for(Reservation $r): self
    {
        return new self($r->id, $r->branch_id, $r->customer_id, $r->number, $r->currency,
            (int) ($r->penalty_amount ?? 0), (string) ($r->penalty_currency ?? $r->currency));
    }
}

<?php

namespace App\Modules\Reservations\Application\Actions;

use App\Modules\Reservations\Domain\Models\Reservation;

/**
 * Pagamentos Y4: dados de uma reserva para registar o pré-pagamento. Respeita o BranchScope de quem está autenticado
 * (devolve null se a reserva não for visível). Com `$lock` bloqueia a linha até ao fim da transacção de quem chama.
 */
class ReservationForPayment
{
    /**
     * @return array{id: int, number: string, branch_id: int, return_branch_id: int, customer_id: int, status: string, status_label: string, open: bool, currency: string, total: int, requires_prepayment: bool, penalty_amount: int|null, penalty_currency: string|null}|null
     */
    public function handle(int $reservationId, bool $lock = false): ?array
    {
        $r = Reservation::query()->when($lock, fn ($q) => $q->lockForUpdate())->find($reservationId);

        return $r === null ? null : [
            'id' => $r->id, 'number' => $r->number, 'branch_id' => $r->branch_id, 'return_branch_id' => $r->return_branch_id,
            'customer_id' => $r->customer_id, 'status' => $r->status->value, 'status_label' => $r->status->label(), 'open' => $r->status->isOpen(),
            'currency' => (string) $r->currency, 'total' => (int) $r->total, 'requires_prepayment' => (bool) $r->requires_prepayment,
            'penalty_amount' => $r->penalty_amount === null ? null : (int) $r->penalty_amount, 'penalty_currency' => $r->penalty_currency,
        ];
    }
}

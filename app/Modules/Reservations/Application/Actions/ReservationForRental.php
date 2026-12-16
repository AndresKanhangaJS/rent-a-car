<?php

namespace App\Modules\Reservations\Application\Actions;

use App\Modules\Reservations\Domain\Enums\ReservationStatus;
use App\Modules\Reservations\Domain\Models\Reservation;

/** RF-16: dados de uma reserva confirmada para o contrato (Rentals). Só leitura; só da delegação indicada, que quem chama já autorizou. */
class ReservationForRental
{
    /**
     * @return array<string, mixed>|null
     */
    public function handle(int $reservationId, int $branchId): ?array
    {
        $r = Reservation::query()->withoutGlobalScopes()->where('branch_id', $branchId)->where('status', ReservationStatus::Confirmed)->find($reservationId);

        return $r === null ? null : [
            'id' => $r->id, 'number' => $r->number, 'branch_id' => $r->branch_id, 'return_branch_id' => $r->return_branch_id,
            'customer_id' => $r->customer_id, 'driver_id' => $r->driver_id,
            'category_id' => $r->category_id, 'model_id' => $r->model_id, 'vehicle_id' => $r->vehicle_id,
            'pickup_at' => $r->pickup_at->toIso8601String(), 'return_at' => $r->return_at->toIso8601String(),
            'extras' => $r->extras, 'manual_discount_bp' => $r->manual_discount_bp, 'currency' => $r->currency, 'total' => $r->total, 'deposit_amount' => $r->deposit_amount,
            'quote' => $r->quote, 'requires_prepayment' => $r->requires_prepayment,
        ];
    }

    /** Delegação de uma reserva visível ao utilizador autenticado (BranchScope), ou null. */
    public function visibleBranch(int $reservationId): ?int
    {
        $branchId = Reservation::query()->whereKey($reservationId)->value('branch_id');

        return $branchId === null ? null : (int) $branchId;
    }
}

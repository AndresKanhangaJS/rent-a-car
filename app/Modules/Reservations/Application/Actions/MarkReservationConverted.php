<?php

namespace App\Modules\Reservations\Application\Actions;

use App\Modules\Reservations\Application\ReservationRules;
use App\Modules\Reservations\Domain\Enums\ReservationStatus;
use App\Modules\Reservations\Domain\Models\Reservation;
use Illuminate\Support\Facades\DB;

/** §6: Rentals marca a reserva confirmada como convertida em contrato (estado final). */
class MarkReservationConverted
{
    /** `$branchId`: delegação que quem chama já autorizou (a reserva tem de ser dela). */
    public function handle(int $reservationId, int $branchId): void
    {
        DB::transaction(function () use ($reservationId, $branchId) {
            $r = Reservation::query()->withoutGlobalScopes()->where('branch_id', $branchId)->lockForUpdate()->findOrFail($reservationId);
            if ($r->status !== ReservationStatus::Confirmed) {
                ReservationRules::fail('reservation', 'Só reservas confirmadas podem ser convertidas em contrato.');
            }
            $r->fill(['status' => ReservationStatus::Converted])->save();
        }, 3);
    }
}

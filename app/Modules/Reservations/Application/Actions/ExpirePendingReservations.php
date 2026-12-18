<?php

namespace App\Modules\Reservations\Application\Actions;

use App\Modules\Reservations\Application\Events\ReservationEnded;
use App\Modules\Reservations\Domain\Enums\ReservationStatus;
use App\Modules\Reservations\Domain\Models\Reservation;
use Illuminate\Support\Facades\DB;

/** RF-09 / RN-07: pendentes fora do prazo passam a canceladas (expiradas), sem penalização nem email. */
class ExpirePendingReservations
{
    public function handle(): int
    {
        $count = 0;

        Reservation::query()->withoutGlobalScopes()->where('status', ReservationStatus::Pending)->where('hold_expires_at', '<=', now())
            ->select('id')->chunkById(200, function ($chunk) use (&$count) {
                foreach ($chunk as $row) {
                    $count += DB::transaction(function () use ($row) {
                        $r = Reservation::query()->withoutGlobalScopes()->lockForUpdate()->find($row->id);
                        if ($r === null || $r->status !== ReservationStatus::Pending || $r->hold_expires_at?->isFuture() !== false) {
                            return 0;
                        }

                        $r->fill(['status' => ReservationStatus::Cancelled, 'expired' => true, 'cancelled_at' => now(), 'cancel_reason' => 'Expirada'])->save();
                        event(ReservationEnded::for($r));

                        return 1;
                    }, 3);
                }
            });

        return $count;
    }
}

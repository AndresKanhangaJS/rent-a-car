<?php

namespace App\Modules\Reservations\Application\Actions;

use App\Models\User;
use App\Modules\Reservations\Application\Events\ReservationEnded;
use App\Modules\Reservations\Application\ReservationRules;
use App\Modules\Reservations\Domain\Enums\ReservationStatus;
use App\Modules\Reservations\Domain\Models\BranchReservationSettings;
use App\Modules\Reservations\Domain\Models\Reservation;
use Illuminate\Support\Facades\DB;

/** RF-08 / RN-16: só confirmadas, a partir de levantamento + tolerância da delegação. */
class MarkNoShow
{
    public function handle(Reservation $reservation, User $by): Reservation
    {
        return DB::transaction(function () use ($reservation, $by) {
            $locked = Reservation::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($reservation->id);
            if ($locked->status !== ReservationStatus::Confirmed) {
                ReservationRules::fail('reservation', 'Só é possível marcar a não comparência em reservas confirmadas.');
            }

            $settings = BranchReservationSettings::forBranch($locked->branch_id);
            $allowedFrom = $locked->pickup_at->copy()->addMinutes($settings->no_show_after_minutes);
            if (now()->lessThan($allowedFrom)) {
                ReservationRules::fail('reservation', 'Só pode marcar a não comparência a partir de '.$allowedFrom->setTimezone('Africa/Luanda')->format('d/m/Y H:i').'.');
            }

            $penalty = ReservationRules::penalty($settings->no_show_fee_type->value, $settings->no_show_fee_bp, $settings->no_show_fee_amount,
                $settings->fee_currency, $locked->total, $locked->currency);

            $locked->fill([
                'status' => ReservationStatus::NoShow, 'no_show_at' => now(), 'no_show_by' => $by->id,
                'penalty_amount' => $penalty['amount'] ?? null, 'penalty_currency' => $penalty['currency'] ?? null,
            ])->save();
            event(ReservationEnded::for($locked));

            return $locked;
        }, 3);
    }
}

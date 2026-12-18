<?php

namespace App\Modules\Reservations\Application\Actions;

use App\Models\User;
use App\Modules\Reservations\Application\CustomerNotifier;
use App\Modules\Reservations\Application\Events\ReservationEnded;
use App\Modules\Reservations\Application\ReservationRules;
use App\Modules\Reservations\Domain\Enums\ReservationStatus;
use App\Modules\Reservations\Domain\Models\BranchReservationSettings;
use App\Modules\Reservations\Domain\Models\Reservation;
use App\Modules\Reservations\Notifications\ReservationNotice;
use Illuminate\Support\Facades\DB;

/** RF-07 / RN-15 / RN-17: cancela com motivo e regista a penalização devida (sem cobrança). */
class CancelReservation
{
    public function __construct(private readonly CustomerNotifier $notifier) {}

    /**
     * Penalização que se aplicaria agora (para mostrar antes de confirmar).
     *
     * @return array{amount: int, currency: string}|null
     */
    public function preview(Reservation $reservation): ?array
    {
        if ($reservation->status !== ReservationStatus::Confirmed) {
            return null;
        }

        $settings = BranchReservationSettings::forBranch($reservation->branch_id);
        if (now()->lessThan($reservation->pickup_at->copy()->subHours($settings->free_cancellation_hours))) {
            return null;
        }

        return ReservationRules::penalty($settings->cancellation_fee_type->value, $settings->cancellation_fee_bp, $settings->cancellation_fee_amount,
            $settings->fee_currency, $reservation->total, $reservation->currency);
    }

    public function handle(Reservation $reservation, string $reason, User $by): Reservation
    {
        $wasConfirmed = false;

        $saved = DB::transaction(function () use ($reservation, $reason, $by, &$wasConfirmed) {
            $locked = Reservation::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($reservation->id);
            if (! $locked->status->isOpen()) {
                ReservationRules::fail('reservation', 'Esta reserva já não pode ser alterada.');
            }

            $wasConfirmed = $locked->status === ReservationStatus::Confirmed;
            $penalty = $this->preview($locked);

            $locked->fill([
                'status' => ReservationStatus::Cancelled, 'hold_expires_at' => null,
                'cancelled_at' => now(), 'cancelled_by' => $by->id, 'cancel_reason' => $reason,
                'penalty_amount' => $penalty['amount'] ?? null, 'penalty_currency' => $penalty['currency'] ?? null,
            ])->save();
            event(ReservationEnded::for($locked));

            return $locked;
        }, 3);

        if ($wasConfirmed) {
            $this->notifier->send($saved, ReservationNotice::CANCELLED);
        }

        return $saved;
    }
}

<?php

namespace App\Modules\Reservations\Application\Actions;

use App\Models\User;
use App\Modules\Reservations\Application\CustomerNotifier;
use App\Modules\Reservations\Application\ReservationGuard;
use App\Modules\Reservations\Application\ReservationPricing;
use App\Modules\Reservations\Application\ReservationRules;
use App\Modules\Reservations\Domain\Enums\ReservationStatus;
use App\Modules\Reservations\Domain\Models\Reservation;
use App\Modules\Reservations\Notifications\ReservationNotice;

/** RF-04: confirma uma pendente dentro do prazo; elegibilidade completa, disponibilidade e fotografia do preço (R9, RN-08). */
class ConfirmReservation
{
    public function __construct(
        private readonly ReservationGuard $guard,
        private readonly ReservationRules $rules,
        private readonly ReservationPricing $pricing,
        private readonly CustomerNotifier $notifier,
    ) {}

    /**
     * @return list<string> avisos
     */
    public function handle(Reservation $reservation, User $by): array
    {
        self::assertPending($reservation);
        $warnings = $this->rules->assertCustomer($reservation->branch_id, $reservation->customer_id, $reservation->driver_id, true);

        $confirmed = $this->guard->withReservation($reservation, function (Reservation $locked) use ($by) {
            self::assertPending($locked);

            $this->guard->assertAvailable(
                ['branch_id' => $locked->branch_id, 'category_id' => $locked->category_id, 'model_id' => $locked->model_id, 'vehicle_id' => $locked->vehicle_id],
                $locked->pickup_at, $locked->blocks_until, $locked->id,
            );
            $this->pricing->apply($locked);
            $locked->fill(['status' => ReservationStatus::Confirmed, 'hold_expires_at' => null, 'confirmed_at' => now(), 'confirmed_by' => $by->id])->save();

            return $locked;
        });

        $this->notifier->send($confirmed, ReservationNotice::CONFIRMED);

        return $warnings;
    }

    private static function assertPending(Reservation $reservation): void
    {
        if ($reservation->status !== ReservationStatus::Pending) {
            ReservationRules::fail('reservation', 'Só é possível confirmar reservas pendentes.');
        }
        if (! $reservation->isActive()) {
            ReservationRules::fail('reservation', 'A reserva expirou. Crie uma nova.');
        }
    }
}

<?php

namespace App\Modules\Reservations\Application\Actions;

use App\Modules\Reservations\Application\CustomerNotifier;
use App\Modules\Reservations\Application\ReservationGuard;
use App\Modules\Reservations\Application\ReservationPricing;
use App\Modules\Reservations\Domain\Enums\ReservationStatus;
use App\Modules\Reservations\Domain\Models\Reservation;
use App\Modules\Reservations\Notifications\ReservationNotice;

/** RF-06: atribui ou retira a viatura concreta (RN-06). Muda o alvo do preço, por isso recalcula (RN-11). */
class AssignVehicle
{
    public function __construct(
        private readonly ReservationGuard $guard,
        private readonly ReservationPricing $pricing,
        private readonly CustomerNotifier $notifier,
    ) {}

    public function handle(Reservation $reservation, ?int $vehicleId): Reservation
    {
        SaveReservation::assertOpen($reservation);
        $changed = false;

        $saved = $this->guard->withReservation($reservation, function (Reservation $locked) use ($vehicleId, &$changed) {
            SaveReservation::assertOpen($locked);

            $locked->vehicle_id = $vehicleId;
            if (! $locked->isDirty('vehicle_id')) {
                return $locked;
            }

            if ($vehicleId !== null) {
                $this->guard->assertAvailable(
                    ['branch_id' => $locked->branch_id, 'category_id' => $locked->category_id, 'model_id' => $locked->model_id, 'vehicle_id' => $vehicleId],
                    $locked->pickup_at, $locked->blocks_until, $locked->id,
                );
            }

            $before = $locked->total;
            $this->pricing->apply($locked);
            $changed = $locked->status === ReservationStatus::Confirmed && $locked->total !== $before;
            $locked->save();

            return $locked;
        });

        if ($changed) {
            $this->notifier->send($saved, ReservationNotice::CHANGED);
        }

        return $saved;
    }
}

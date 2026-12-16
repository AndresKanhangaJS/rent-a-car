<?php

namespace App\Modules\Reservations\Application;

use App\Modules\Customers\Application\Actions\CustomerDirectory;
use App\Modules\Reservations\Domain\Models\Reservation;
use App\Modules\Reservations\Notifications\ReservationNotice;
use App\Modules\Reservations\Notifications\ReservationRecipient;

/** RN-22: envia o email ao cliente; sem email, regista aviso no histórico. */
class CustomerNotifier
{
    public function __construct(private readonly CustomerDirectory $customers) {}

    public function send(Reservation $reservation, string $kind): void
    {
        $email = $this->customers->profile($reservation->customer_id)['email'] ?? null;

        if ($email === null || $email === '') {
            activity('reservations')->performedOn($reservation)->event('email-skipped')
                ->withProperties(['kind' => $kind])->log('Cliente sem email: notificação não enviada');

            return;
        }

        (new ReservationRecipient($reservation->customer_id))->notify(new ReservationNotice($reservation->id, $kind));
    }
}

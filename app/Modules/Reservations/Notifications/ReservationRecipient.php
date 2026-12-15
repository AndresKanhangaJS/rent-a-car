<?php

namespace App\Modules\Reservations\Notifications;

use App\Modules\Customers\Application\Actions\CustomerDirectory;
use Illuminate\Notifications\Notifiable;

/**
 * Destinatário de emails de reserva: só o ID do cliente vai para a fila; o email é lido no envio
 * (dados pessoais fora do Redis, do Horizon e de `failed_jobs`).
 */
class ReservationRecipient
{
    use Notifiable;

    public function __construct(public readonly int $customerId) {}

    public function routeNotificationForMail(): ?string
    {
        $email = app(CustomerDirectory::class)->profile($this->customerId)['email'] ?? null;

        return $email === '' ? null : $email;
    }

    public function getKey(): int
    {
        return $this->customerId;
    }
}

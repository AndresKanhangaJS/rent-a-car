<?php

namespace App\Modules\Reservations\Console;

use App\Modules\Reservations\Application\Actions\ExpirePendingReservations;
use Illuminate\Console\Command;

/** RF-09: expira as pendentes fora do prazo (agendado a cada minuto). */
class ExpireReservationsCommand extends Command
{
    protected $signature = 'reservations:expire';

    protected $description = 'Cancela as reservas pendentes cujo prazo terminou';

    public function handle(ExpirePendingReservations $expire): int
    {
        $count = $expire->handle();
        if ($count > 0) {
            $this->info("{$count} reserva(s) pendente(s) expirada(s).");
        }

        return self::SUCCESS;
    }
}

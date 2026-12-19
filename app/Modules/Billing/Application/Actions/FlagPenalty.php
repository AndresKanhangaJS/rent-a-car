<?php

namespace App\Modules\Billing\Application\Actions;

use App\Modules\Billing\Application\PendingBook;
use App\Modules\Billing\Domain\Enums\SourceType;
use App\Modules\Reservations\Application\Events\ReservationEnded;

/**
 * RF-04: a penalização de reserva fica em «a facturar manualmente» até estar definido o imposto aplicável (F17,
 * consultor fiscal). Não se emite factura com um imposto presumido.
 */
class FlagPenalty
{
    public const string REASON = 'Falta definir o imposto das penalizações de reserva (consultor fiscal).';

    public function __construct(private readonly PendingBook $pending) {}

    public function handle(ReservationEnded $e): void
    {
        if ($e->penalty > 0) {
            $this->pending->flag(SourceType::Penalty, $e->reservationId, $e->branchId, $e->number, self::REASON);
        }
    }
}

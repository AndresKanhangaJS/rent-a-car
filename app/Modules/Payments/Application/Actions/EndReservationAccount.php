<?php

namespace App\Modules\Payments\Application\Actions;

use App\Modules\Payments\Application\Ledger;
use App\Modules\Payments\Domain\Enums\AccountKind;
use App\Modules\Payments\Domain\Models\PaymentAccount;
use App\Modules\Reservations\Application\Events\ReservationEnded;

/**
 * Y4 / Y5 / RN-06: reserva cancelada, expirada ou não comparência. A penalização passa a valor devido e abate primeiro ao
 * pré-pagamento; o resto fica crédito do cliente. Penalização noutra moeda (Y7) fica numa conta própria.
 * Corre dentro da transacção de Reservations, com a reserva bloqueada.
 */
class EndReservationAccount
{
    public function __construct(private readonly Ledger $ledger) {}

    public function handle(ReservationEnded $e): ?PaymentAccount
    {
        // Sem FOR UPDATE por reservation_id (gap lock e deadlock entre cancelamentos simultâneos). A reserva já está
        // bloqueada por quem chama antes de qualquer outra leitura, e a conta da reserva só nasce com esse bloqueio
        // (RecordReservationPayment), por isso esta leitura vê-a; depois bloqueia-se pela chave.
        $id = PaymentAccount::query()->withoutGlobalScopes()->where('kind', AccountKind::Reservation)
            ->where('reservation_id', $e->reservationId)->value('id');
        $account = $id !== null ? $this->ledger->lock((int) $id) : null;

        if ($account === null && $e->penalty <= 0) {
            return null;
        }

        $sameCurrency = $account === null || $account->currency === $e->penaltyCurrency;
        if ($account !== null) {
            $account->fill(['amount' => $sameCurrency ? $e->penalty : 0, 'final' => true])->save();
            $this->ledger->refresh($account);
            if ($sameCurrency || $e->penalty <= 0) {
                return $account;
            }
        }

        $penalty = new PaymentAccount;
        $penalty->fill([
            'kind' => $account === null ? AccountKind::Reservation : AccountKind::Penalty, 'reservation_id' => $e->reservationId,
            'branch_id' => $e->branchId, 'customer_id' => $e->customerId, 'number' => $e->number, 'currency' => $e->penaltyCurrency,
            'amount' => $e->penalty, 'final' => true,
        ])->save();

        return $this->ledger->refresh($penalty);
    }
}

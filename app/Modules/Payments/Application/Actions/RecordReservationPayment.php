<?php

namespace App\Modules\Payments\Application\Actions;

use App\Models\User;
use App\Modules\Payments\Application\Ledger;
use App\Modules\Payments\Domain\Enums\AccountKind;
use App\Modules\Payments\Domain\Enums\EntryType;
use App\Modules\Payments\Domain\Models\PaymentAccount;
use App\Modules\Payments\Domain\Models\PaymentEntry;
use App\Modules\Reservations\Application\Actions\ReservationForPayment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Y4 / Y5: pré-pagamento de uma reserva confirmada (abre a conta da reserva) ou pagamento da penalização de
 * uma reserva terminada. Bloqueia a reserva e depois a conta (ADR 003).
 */
class RecordReservationPayment
{
    public function __construct(
        private readonly ReservationForPayment $reservations,
        private readonly RecordEntry $entries,
        private readonly Ledger $ledger,
    ) {}

    /**
     * @param  array{amount: int, method?: string|null, reference?: string|null, notes?: string|null, received_at?: CarbonImmutable|null, branch_id: int}  $data
     */
    public function handle(int $reservationId, array $data, User $by): PaymentEntry
    {
        return DB::transaction(function () use ($reservationId, $data, $by) {
            $r = $this->reservations->handle($reservationId, lock: true) ?? abort(404);

            if ($r['status'] === 'pending') {
                Ledger::fail('amount', 'Confirme a reserva antes de registar o pré-pagamento.');
            }
            if ($r['status'] === 'confirmed') {
                $account = PaymentAccount::query()->withoutGlobalScopes()->where('kind', AccountKind::Reservation)->where('reservation_id', $r['id'])->first();
                if ($account === null) {
                    $account = new PaymentAccount;
                    $account->fill([
                        'kind' => AccountKind::Reservation, 'reservation_id' => $r['id'], 'branch_id' => $r['branch_id'], 'customer_id' => $r['customer_id'],
                        'number' => $r['number'], 'currency' => $r['currency'], 'amount' => 0, 'final' => false,
                    ])->save();
                }
            } else {
                // Reserva terminada: só se paga a penalização que ficou em dívida; convertida paga-se no contrato.
                $account = PaymentAccount::query()->withoutGlobalScopes()->where('reservation_id', $r['id'])
                    ->whereIn('kind', [AccountKind::Reservation, AccountKind::Penalty])->where('balance', '>', 0)->orderBy('id')->first()
                    ?? Ledger::fail('amount', $r['status'] === 'converted' ? 'Esta reserva já é um contrato: registe o pagamento no contrato.' : 'Esta reserva não tem valores em dívida.');
            }

            return $this->entries->apply($this->ledger->lock($account->id), [...$data, 'type' => EntryType::Payment->value], $by);
        }, 3);
    }
}

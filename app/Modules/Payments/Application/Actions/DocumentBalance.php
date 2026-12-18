<?php

namespace App\Modules\Payments\Application\Actions;

use App\Modules\Payments\Domain\Models\PaymentAccount;

/** RF-12: saldo de um contrato ou de uma reserva para outros módulos (painéis, Billing). Só leitura; a autorização é de quem chama. */
class DocumentBalance
{
    /** @return array<string, mixed>|null */
    public function handle(int $contractId): ?array
    {
        return PaymentAccount::query()->withoutGlobalScopes()->where('contract_id', $contractId)->first()?->summary();
    }

    /**
     * Contas de uma reserva (a da reserva e, se a penalização for noutra moeda, a da penalização; depois de convertida, a do contrato).
     * Só as visíveis ao utilizador autenticado: a conta do contrato pode ser de uma delegação que ele não vê.
     *
     * @return list<array<string, mixed>>
     */
    public function forReservation(int $reservationId): array
    {
        return array_values(PaymentAccount::query()->where('reservation_id', $reservationId)->orderBy('id')->get()
            ->map(fn (PaymentAccount $a) => $a->summary())->all());
    }
}

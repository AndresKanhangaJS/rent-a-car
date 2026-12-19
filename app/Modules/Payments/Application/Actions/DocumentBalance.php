<?php

namespace App\Modules\Payments\Application\Actions;

use App\Modules\Payments\Domain\Enums\EntryStatus;
use App\Modules\Payments\Domain\Enums\EntryType;
use App\Modules\Payments\Domain\Models\PaymentAccount;
use App\Modules\Payments\Domain\Models\PaymentEntry;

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

    /**
     * Pagamentos válidos de um contrato que liquidam valor (pagamentos e caução utilizada), por ordem, com o total
     * líquido pago (para o Billing emitir os recibos dos adiantamentos). Bloqueia a conta (ADR 003: conta antes das
     * tabelas do Billing); dentro da transacção de Payments ela já está bloqueada.
     *
     * @return array{paid: int, applied: int, entries: list<array{id: int, number: string, type: string, amount: int, branch_id: int}>}|null
     */
    public function contractEntries(int $contractId): ?array
    {
        $id = PaymentAccount::query()->withoutGlobalScopes()->where('contract_id', $contractId)->value('id');
        $a = $id === null ? null : PaymentAccount::query()->withoutGlobalScopes()->lockForUpdate()->find((int) $id);

        return $a === null ? null : [
            'paid' => $a->paid, 'applied' => $a->applied,
            'entries' => array_values($a->entries()->where('status', EntryStatus::Valid)
                ->whereIn('type', [EntryType::Payment, EntryType::DepositApplied])->orderBy('received_at')->orderBy('id')
                ->get(['id', 'number', 'type', 'amount', 'branch_id'])
                ->map(fn (PaymentEntry $e) => ['id' => $e->id, 'number' => $e->number, 'type' => $e->type->value, 'amount' => $e->amount, 'branch_id' => $e->branch_id])
                ->all()),
        ];
    }

    /**
     * Um movimento válido, para o Billing repetir um recibo que ficou pendente.
     *
     * @return array{id: int, number: string, type: string, amount: int, currency: string, branch_id: int, contract_id: int|null, created_by: int}|null
     */
    public function entry(int $entryId): ?array
    {
        $e = PaymentEntry::query()->withoutGlobalScopes()->with('account')->where('status', EntryStatus::Valid)->find($entryId);

        return $e === null ? null : [
            'id' => $e->id, 'number' => $e->number, 'type' => $e->type->value, 'amount' => $e->amount, 'currency' => $e->currency,
            'branch_id' => $e->branch_id, 'contract_id' => $e->account->contract_id, 'created_by' => $e->created_by,
        ];
    }
}

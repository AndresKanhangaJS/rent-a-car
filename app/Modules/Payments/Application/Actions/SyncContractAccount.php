<?php

namespace App\Modules\Payments\Application\Actions;

use App\Modules\Payments\Application\Ledger;
use App\Modules\Payments\Domain\Enums\AccountKind;
use App\Modules\Payments\Domain\Enums\EntryStatus;
use App\Modules\Payments\Domain\Models\PaymentAccount;
use App\Modules\Rentals\Application\Events\RentalAmountDue;

/**
 * Conta do contrato (RN-04, Y3, Y4). Corre dentro da transacção de Rentals, com o contrato já bloqueado. Um contrato que
 * vem de uma reserva fica com a conta dela: os pré-pagamentos passam a contar no contrato sem copiar movimentos.
 */
class SyncContractAccount
{
    public function __construct(private readonly Ledger $ledger) {}

    public function handle(RentalAmountDue $e): PaymentAccount
    {
        // Sem FOR UPDATE por contract_id: num valor ainda inexistente seria um gap lock e dois check-outs simultâneos
        // dariam deadlock. O contrato já está bloqueado por quem chama e a conta dele nasce no check-out, numa transacção
        // já confirmada; quando existe, bloqueia-se pela chave.
        $id = PaymentAccount::query()->withoutGlobalScopes()->where('contract_id', $e->contractId)->value('id');
        $account = $id !== null ? $this->ledger->lock((int) $id) : null;
        if ($account === null && $e->reservationId !== null) {
            // Leitura bloqueante de propósito: uma leitura simples podia não ver um pré-pagamento acabado de confirmar e
            // criar uma segunda conta. Um eventual deadlock aqui é repetido pelo RentalLocking (check-out).
            $account = PaymentAccount::query()->withoutGlobalScopes()->where('kind', AccountKind::Reservation)
                ->where('reservation_id', $e->reservationId)->lockForUpdate()->first();
        }

        if ($account !== null && $account->currency !== $e->currency && $account->entries()->where('status', EntryStatus::Valid)->exists()) {
            Ledger::fail('currency', "Os pagamentos já registados estão em {$account->currency} e o contrato em {$e->currency}. Contacte a sede.");
        }

        $account ??= new PaymentAccount;
        $account->fill([
            'kind' => AccountKind::Contract, 'contract_id' => $e->contractId, 'reservation_id' => $e->reservationId,
            'branch_id' => $e->branchId, 'return_branch_id' => $e->returnBranchId, 'customer_id' => $e->customerId,
            'number' => $e->number, 'currency' => $e->currency, 'amount' => $e->amount, 'final' => $e->final,
        ])->save();

        return $this->ledger->refresh($account);
    }
}

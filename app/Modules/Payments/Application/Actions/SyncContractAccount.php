<?php

namespace App\Modules\Payments\Application\Actions;

use App\Modules\Payments\Application\Ledger;
use App\Modules\Payments\Domain\Enums\AccountKind;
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
        $account = PaymentAccount::query()->withoutGlobalScopes()->where('contract_id', $e->contractId)->lockForUpdate()->first();
        if ($account === null && $e->reservationId !== null) {
            $account = PaymentAccount::query()->withoutGlobalScopes()->where('kind', AccountKind::Reservation)
                ->where('reservation_id', $e->reservationId)->lockForUpdate()->first();
        }

        if ($account !== null && $account->currency !== $e->currency && $account->entries()->exists()) {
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

<?php

namespace App\Modules\Payments\Application\Actions;

use App\Modules\Payments\Application\Ledger;
use App\Modules\Payments\Domain\Enums\EntryType;
use App\Modules\Payments\Domain\Enums\PaymentMethod;
use App\Modules\Payments\Domain\Models\PaymentAccount;
use App\Modules\Payments\Domain\Models\PaymentEntry;
use App\Modules\Rentals\Application\Events\RentalCheckedOut;

/** Y2 / CA-02: a caução registada no check-out passa a movimento «caução recebida», sem pedir os dados outra vez. */
class ReceiveContractDeposit
{
    public function __construct(private readonly Ledger $ledger) {}

    public function handle(RentalCheckedOut $e): ?PaymentEntry
    {
        if ($e->depositAmount <= 0 || $e->depositMethod === null) {
            return null;
        }

        $account = PaymentAccount::query()->withoutGlobalScopes()->where('contract_id', $e->contractId)->lockForUpdate()->firstOrFail();

        return $this->ledger->record($account, [
            'type' => EntryType::DepositIn, 'amount' => $e->depositAmount, 'method' => PaymentMethod::from($e->depositMethod),
            'reference' => $e->depositReference, 'notes' => 'Caução registada no check-out.',
        ], $e->userId);
    }
}

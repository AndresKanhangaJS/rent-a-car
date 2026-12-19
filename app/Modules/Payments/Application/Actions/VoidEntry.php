<?php

namespace App\Modules\Payments\Application\Actions;

use App\Models\User;
use App\Modules\Payments\Application\Events\PaymentEntryVoided;
use App\Modules\Payments\Application\Ledger;
use App\Modules\Payments\Domain\Enums\EntryStatus;
use App\Modules\Payments\Domain\Enums\EntryType;
use App\Modules\Payments\Domain\Models\PaymentEntry;
use Illuminate\Support\Facades\DB;

/** RF-07 / RN-07 / Y9: anula um movimento do próprio dia (hora de Luanda), com motivo. Depois disso, só o movimento contrário. */
class VoidEntry
{
    public function __construct(private readonly Ledger $ledger) {}

    public function handle(PaymentEntry $entry, string $reason, User $by): PaymentEntry
    {
        return DB::transaction(function () use ($entry, $reason, $by) {
            $account = $this->ledger->lock($entry->account_id);
            $e = PaymentEntry::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($entry->id);

            if ($e->status !== EntryStatus::Valid) {
                Ledger::fail('entry', 'Este movimento já foi anulado.');
            }
            if ($e->type === EntryType::DepositIn) {
                Ledger::fail('entry', 'A caução recebida no check-out não se anula. Registe uma devolução de caução.');
            }
            if ($e->created_at?->setTimezone('Africa/Luanda')->toDateString() !== now('Africa/Luanda')->toDateString()) {
                Ledger::fail('entry', 'Só se anulam movimentos do próprio dia. Registe um reembolso.');
            }

            $e->fill(['status' => EntryStatus::Voided, 'voided_at' => now(), 'voided_by' => $by->id, 'void_reason' => trim($reason)])->save();
            $this->ledger->refresh($account);
            event(new PaymentEntryVoided($e->id, $e->number, trim($reason), $by->id));

            activity('payments')->event('voided')->causedBy($by)->performedOn($e)
                ->withProperties(['amount' => $e->amount, 'currency' => $e->currency, 'reason' => trim($reason)])->log("Movimento {$e->number} anulado");

            return $e;
        }, 3);
    }
}

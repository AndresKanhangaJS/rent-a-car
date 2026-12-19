<?php

namespace App\Modules\Payments\Application;

use App\Models\User;
use App\Modules\Payments\Application\Events\PaymentEntryRecorded;
use App\Modules\Payments\Domain\Enums\EntryStatus;
use App\Modules\Payments\Domain\Enums\EntryType;
use App\Modules\Payments\Domain\Enums\PaymentMethod;
use App\Modules\Payments\Domain\Models\PaymentAccount;
use App\Modules\Payments\Domain\Models\PaymentEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regras comuns dos movimentos (spec Pagamentos RN-04, RN-05). Chamar dentro de transacção.
 * Ordem de bloqueio (ADR 003): reserva ou contrato (quando quem chama os bloqueia) → conta → sequência.
 */
class Ledger
{
    public function __construct(private readonly PaymentNumber $numbers) {}

    public static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public function lock(int $accountId): PaymentAccount
    {
        return PaymentAccount::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($accountId);
    }

    /**
     * Grava um movimento na conta bloqueada e recalcula-a.
     *
     * @param  array{type: EntryType, amount: int, method?: PaymentMethod|null, reference?: string|null, notes?: string|null, received_at?: CarbonImmutable|null, branch_id?: int|null}  $data
     */
    public function record(PaymentAccount $account, array $data, User|int $by): PaymentEntry
    {
        $branchId = (int) ($data['branch_id'] ?? $account->branch_id);
        $entry = PaymentEntry::query()->create([
            'branch_id' => $branchId, 'account_id' => $account->id, 'number' => $this->numbers->next($branchId),
            'type' => $data['type'], 'status' => EntryStatus::Valid, 'customer_id' => $account->customer_id,
            'contract_id' => $account->contract_id, 'reservation_id' => $account->reservation_id,
            'method' => $data['method'] ?? null, 'amount' => $data['amount'], 'currency' => $account->currency,
            'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null,
            'received_at' => $data['received_at'] ?? now(), 'created_by' => $by instanceof User ? $by->id : $by,
        ]);
        $this->refresh($account);
        event(PaymentEntryRecorded::for($entry, $account));

        return $entry;
    }

    /** Recalcula os totais da conta a partir dos movimentos válidos (nunca à mão). */
    public function refresh(PaymentAccount $account): PaymentAccount
    {
        $sums = DB::table('payment_entries')->where('account_id', $account->id)->where('status', EntryStatus::Valid->value)
            ->groupBy('type')->pluck(DB::raw('sum(amount)'), 'type')->map(fn ($v) => (int) $v);
        $sum = fn (EntryType $t): int => (int) ($sums[$t->value] ?? 0);

        $paid = $sum(EntryType::Payment) - $sum(EntryType::Refund);
        $applied = $sum(EntryType::DepositApplied);
        $held = $sum(EntryType::DepositIn) - $sum(EntryType::DepositOut) - $applied;
        if ($held < 0) {
            self::fail('amount', 'A caução já foi devolvida ou utilizada.');
        }
        // Revisão de segurança: um reembolso nunca fica sem o pagamento que o suporta.
        if ($paid < 0) {
            self::fail('amount', 'Este pagamento já foi reembolsado. Anule primeiro o reembolso.');
        }

        $account->fill(['paid' => $paid, 'applied' => $applied, 'deposit_held' => $held, 'balance' => $account->amount - $paid - $applied])->save();

        return $account;
    }
}

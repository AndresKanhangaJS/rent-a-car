<?php

namespace App\Modules\Payments\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Payments\Application\Ledger;
use App\Modules\Payments\Domain\Enums\AccountKind;
use App\Modules\Payments\Domain\Enums\EntryType;
use App\Modules\Payments\Domain\Enums\PaymentMethod;
use App\Modules\Payments\Domain\Models\PaymentAccount;
use App\Modules\Payments\Domain\Models\PaymentEntry;
use App\Modules\Shared\Domain\Money\Amount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * RF-01, RF-03, RF-04, RF-06: pagamento, devolução ou utilização da caução e reembolso numa conta existente.
 * A conta fica bloqueada até ao fim (CA-05): dois pedidos simultâneos nunca usam a mesma caução duas vezes.
 */
class RecordEntry
{
    public function __construct(private readonly Ledger $ledger) {}

    /**
     * @param  array{type: string, amount: int, method?: string|null, reference?: string|null, notes?: string|null, received_at?: CarbonImmutable|null, branch_id: int}  $data
     */
    public function handle(PaymentAccount $account, array $data, User $by): PaymentEntry
    {
        return DB::transaction(fn () => $this->apply($this->ledger->lock($account->id), $data, $by), 3);
    }

    /**
     * Regras de RN-05, RN-08, RN-09 e Y6 sobre a conta já bloqueada.
     *
     * @param  array{type: string, amount: int, method?: string|null, reference?: string|null, notes?: string|null, received_at?: CarbonImmutable|null, branch_id: int}  $data
     */
    public function apply(PaymentAccount $a, array $data, User $by): PaymentEntry
    {
        $type = EntryType::from($data['type']);
        $amount = (int) $data['amount'];
        $method = isset($data['method']) ? PaymentMethod::from($data['method']) : null;
        $money = fn (int $v) => self::format($v, $a->currency);

        if ($amount <= 0 || $amount > Amount::MAX) {
            Ledger::fail('amount', 'Indique um valor válido.');
        }
        if (! in_array($data['branch_id'], array_filter([$a->branch_id, $a->return_branch_id]), true)) {
            Ledger::fail('branch_id', 'Escolha a delegação do documento.');
        }
        if ($type->isDeposit() && $a->kind !== AccountKind::Contract) {
            Ledger::fail('type', 'A caução só existe nos contratos.');
        }
        if ($type === EntryType::DepositIn) {
            Ledger::fail('type', 'A caução recebida regista-se no check-out do contrato.');
        }

        if ($type === EntryType::DepositApplied) {
            $method = null;
        } elseif ($method === null) {
            Ledger::fail('method', 'Escolha a forma de pagamento.');
        } elseif (! $method->allowedFor($type)) {
            Ledger::fail('method', 'A pré-autorização de cartão só serve para a caução.');
        }
        $reference = trim((string) ($data['reference'] ?? ''));
        if ($method?->needsReference() === true && $reference === '') {
            Ledger::fail('reference', 'Indique a referência do comprovativo.');
        }
        $notes = trim((string) ($data['notes'] ?? ''));

        match ($type) {
            EntryType::DepositOut => $amount > $a->deposit_held ? Ledger::fail('amount', 'A caução disponível é '.$money($a->deposit_held).'.') : null,
            EntryType::DepositApplied => match (true) {
                $amount > $a->deposit_held => Ledger::fail('amount', 'A caução disponível é '.$money($a->deposit_held).'.'),
                $amount > max(0, $a->balance) => Ledger::fail('amount', 'O saldo do contrato é '.$money(max(0, $a->balance)).'.'),
                default => null,
            },
            EntryType::Refund => match (true) {
                ! $by->hasPermissionTo(Permission::PaymentsRefund->value) => Ledger::fail('type', 'Só o gestor ou o financeiro podem reembolsar.'),
                $notes === '' => Ledger::fail('notes', 'Indique o motivo do reembolso.'),
                $amount > min($a->credit(), $a->paid) => Ledger::fail('amount', 'O valor reembolsável neste documento é '.$money(max(0, min($a->credit(), $a->paid))).'.'),
                default => null,
            },
            default => null,
        };

        $entry = $this->ledger->record($a, [
            'type' => $type, 'amount' => $amount, 'method' => $method, 'reference' => $reference === '' ? null : $reference,
            'notes' => $notes === '' ? null : $notes, 'received_at' => $data['received_at'] ?? null, 'branch_id' => $data['branch_id'],
        ], $by);

        if ($type === EntryType::Refund) {
            activity('payments')->event('refunded')->causedBy($by)->performedOn($entry)
                ->withProperties(['amount' => $amount, 'currency' => $a->currency, 'reason' => $notes])->log("Reembolso {$entry->number}");
        }

        return $entry;
    }

    public static function format(int $amount, string $currency): string
    {
        return number_format($amount / 100, 2, ',', '.').' '.$currency;
    }
}

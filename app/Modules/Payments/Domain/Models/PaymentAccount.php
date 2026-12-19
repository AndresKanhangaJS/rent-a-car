<?php

namespace App\Modules\Payments\Domain\Models;

use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Payments\Domain\Enums\AccountKind;
use App\Modules\Payments\Domain\Scopes\PaymentAccountScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Conta de um documento (spec Pagamentos §7). `amount` vem de Rentals ou Reservations; `paid`, `applied`,
 * `deposit_held` e `balance` só se alteram pelo `Ledger`, a partir dos movimentos.
 *
 * @property int $id
 * @property int $branch_id
 * @property int|null $return_branch_id
 * @property int $customer_id
 * @property AccountKind $kind
 * @property int|null $contract_id
 * @property int|null $reservation_id
 * @property string $number
 * @property string $currency
 * @property int $amount
 * @property bool $final
 * @property int $paid
 * @property int $applied
 * @property int $deposit_held
 * @property int $balance
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Branch $branch
 * @property-read Branch|null $returnBranch
 */
#[Fillable([
    'branch_id', 'return_branch_id', 'customer_id', 'kind', 'contract_id', 'reservation_id', 'number', 'currency', 'amount', 'final',
    'paid', 'applied', 'deposit_held', 'balance',
])]
class PaymentAccount extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope(new PaymentAccountScope);
        static::deleting(fn () => throw new LogicException('As contas de pagamento nunca são eliminadas.'));
        // Invariante (CHECK na BD): o saldo deriva sempre do valor devido e dos totais dos movimentos.
        static::saving(function (PaymentAccount $a) {
            $a->balance = (int) $a->amount - (int) ($a->paid ?? 0) - (int) ($a->applied ?? 0);
        });
    }

    protected function casts(): array
    {
        return [
            'kind' => AccountKind::class, 'final' => 'boolean',
            'branch_id' => 'integer', 'return_branch_id' => 'integer', 'customer_id' => 'integer', 'contract_id' => 'integer', 'reservation_id' => 'integer',
            'amount' => 'integer', 'paid' => 'integer', 'applied' => 'integer', 'deposit_held' => 'integer', 'balance' => 'integer',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function returnBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'return_branch_id');
    }

    /** @return HasMany<PaymentEntry, $this> */
    public function entries(): HasMany
    {
        // As entradas são filtradas pela delegação onde foram registadas; quem vê a conta vê todos os movimentos dela.
        return $this->hasMany(PaymentEntry::class, 'account_id')->withoutGlobalScopes();
    }

    /** Valor que ainda pode ser reembolsado (crédito do cliente). */
    public function credit(): int
    {
        return max(0, -$this->balance);
    }

    /** Valor que ainda pode ser coberto pela caução (RN-05). */
    public function applicable(): int
    {
        return max(0, min($this->deposit_held, $this->balance));
    }

    /** @return array<string, mixed> */
    public function summary(): array
    {
        return [
            'id' => $this->id, 'kind' => $this->kind->value, 'kind_label' => $this->kind->label(), 'number' => $this->number,
            'contract_id' => $this->contract_id, 'reservation_id' => $this->reservation_id,
            'currency' => $this->currency, 'amount' => $this->amount, 'final' => $this->final, 'paid' => $this->paid,
            'applied' => $this->applied, 'deposit_held' => $this->deposit_held, 'balance' => $this->balance,
            'credit' => $this->credit(), 'applicable' => $this->applicable(),
        ];
    }
}

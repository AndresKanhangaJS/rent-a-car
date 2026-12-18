<?php

namespace App\Modules\Payments\Domain\Models;

use App\Models\User;
use App\Modules\Organization\Domain\Concerns\BelongsToBranch;
use App\Modules\Payments\Domain\Enums\EntryStatus;
use App\Modules\Payments\Domain\Enums\EntryType;
use App\Modules\Payments\Domain\Enums\PaymentMethod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Movimento (spec Pagamentos §7, RN-07). Imutável: só passa de válido a anulado, uma vez, com motivo.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $account_id
 * @property string $number
 * @property EntryType $type
 * @property EntryStatus $status
 * @property int $customer_id
 * @property int|null $contract_id
 * @property int|null $reservation_id
 * @property PaymentMethod|null $method
 * @property int $amount
 * @property string $currency
 * @property string|null $reference
 * @property string|null $notes
 * @property CarbonImmutable $received_at
 * @property int $created_by
 * @property CarbonImmutable|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read PaymentAccount $account
 * @property-read User $creator
 * @property-read User|null $voider
 */
#[Fillable([
    'branch_id', 'account_id', 'number', 'type', 'status', 'customer_id', 'contract_id', 'reservation_id', 'method', 'amount', 'currency',
    'reference', 'notes', 'received_at', 'created_by', 'voided_at', 'voided_by', 'void_reason',
])]
class PaymentEntry extends Model
{
    use BelongsToBranch;
    use LogsActivity;

    private const array VOID_FIELDS = ['status', 'voided_at', 'voided_by', 'void_reason', 'updated_at'];

    protected static function booted(): void
    {
        static::updating(function (PaymentEntry $e) {
            $changed = array_keys($e->getDirty());
            if ($e->getOriginal('status') !== EntryStatus::Valid || $e->status !== EntryStatus::Voided || array_diff($changed, self::VOID_FIELDS) !== []) {
                throw new LogicException('Um movimento não pode ser alterado; só anulado uma vez.');
            }
        });
        static::deleting(fn () => throw new LogicException('Os movimentos nunca são eliminados.'));
    }

    protected function casts(): array
    {
        return [
            'type' => EntryType::class, 'status' => EntryStatus::class, 'method' => PaymentMethod::class,
            'received_at' => 'datetime', 'voided_at' => 'datetime',
            'branch_id' => 'integer', 'account_id' => 'integer', 'customer_id' => 'integer', 'contract_id' => 'integer',
            'reservation_id' => 'integer', 'amount' => 'integer', 'created_by' => 'integer', 'voided_by' => 'integer',
        ];
    }

    /** @return BelongsTo<PaymentAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(PaymentAccount::class, 'account_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('payments')
            ->logOnly(['number', 'type', 'status', 'method', 'amount', 'currency', 'reference', 'received_at', 'void_reason'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }
}

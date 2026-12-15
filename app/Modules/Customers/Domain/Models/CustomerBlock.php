<?php

namespace App\Modules\Customers\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Histórico imutável de bloqueios/desbloqueios (RN-05).
 *
 * @property int $id
 * @property int $customer_id
 * @property string $action block|unblock
 * @property int $reason_id
 * @property string|null $notes
 * @property int|null $user_id
 * @property Carbon $created_at
 * @property-read CustomerBlockReason $reason
 * @property-read User|null $author
 */
#[Fillable(['customer_id', 'action', 'reason_id', 'notes', 'user_id'])]
class CustomerBlock extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('O histórico de bloqueios é imutável.'));
        static::deleting(fn () => throw new LogicException('O histórico de bloqueios é imutável.'));
    }

    /** @return BelongsTo<CustomerBlockReason, $this> */
    public function reason(): BelongsTo
    {
        return $this->belongsTo(CustomerBlockReason::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

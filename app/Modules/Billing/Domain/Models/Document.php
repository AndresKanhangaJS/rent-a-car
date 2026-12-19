<?php

namespace App\Modules\Billing\Domain\Models;

use App\Models\User;
use App\Modules\Billing\Domain\Enums\AgtStatus;
use App\Modules\Billing\Domain\Enums\DocumentStatus;
use App\Modules\Billing\Domain\Enums\DocumentType;
use App\Modules\Billing\Domain\Enums\Environment;
use App\Modules\Billing\Domain\Enums\SourceType;
use App\Modules\Organization\Domain\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Documento fiscal emitido (RN-01). Imutável: depois de criado só mudam a anulação (uma vez), a primeira impressão e o
 * estado AGT. Nunca é eliminado.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $series_id
 * @property DocumentType $document_type
 * @property int $number
 * @property string $document_no
 * @property Environment $environment
 * @property CarbonImmutable $document_date
 * @property CarbonImmutable $issued_at
 * @property DocumentStatus $status
 * @property int $customer_id
 * @property string $customer_type
 * @property string|null $customer_nif
 * @property string $customer_name
 * @property string|null $customer_address
 * @property array<string, string|null> $issuer
 * @property string $currency
 * @property int $net_total
 * @property int $tax_total
 * @property int $gross_total
 * @property string $hash
 * @property string|null $previous_hash
 * @property string $hash_control
 * @property SourceType $source_type
 * @property int $source_id
 * @property string|null $source_reference
 * @property int|null $related_document_id
 * @property string|null $reason
 * @property AgtStatus $agt_status
 * @property string|null $agt_request_id
 * @property CarbonImmutable|null $agt_checked_at
 * @property CarbonImmutable|null $printed_at
 * @property string|null $cancel_reason
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property int|null $issued_by
 * @property-read Series $series
 * @property-read Document|null $related
 * @property-read Collection<int, DocumentLine> $lines
 * @property-read Collection<int, ReceiptItem> $receiptItems
 * @property-read User|null $issuedBy
 * @property-read User|null $cancelledBy
 */
#[Table('billing_documents')]
#[Fillable([
    'branch_id', 'series_id', 'document_type', 'number', 'document_no', 'environment', 'document_date', 'issued_at', 'status',
    'customer_id', 'customer_type', 'customer_nif', 'customer_name', 'customer_address', 'issuer', 'currency',
    'net_total', 'tax_total', 'gross_total', 'hash', 'previous_hash', 'hash_control', 'source_type', 'source_id', 'source_reference',
    'related_document_id', 'reason', 'agt_status', 'agt_request_id', 'agt_checked_at', 'printed_at',
    'cancel_reason', 'cancelled_at', 'cancelled_by', 'issued_by',
])]
class Document extends Model
{
    use BelongsToBranch;

    private const array CANCEL_FIELDS = ['status', 'cancel_reason', 'cancelled_at', 'cancelled_by'];

    private const array MUTABLE_FIELDS = ['agt_status', 'agt_request_id', 'agt_checked_at', 'printed_at', 'updated_at'];

    protected static function booted(): void
    {
        static::updating(function (Document $d) {
            $changed = array_keys($d->getDirty());
            $cancelling = array_intersect($changed, self::CANCEL_FIELDS) !== [];
            if ($cancelling && ($d->getOriginal('status') !== DocumentStatus::Issued || $d->status !== DocumentStatus::Cancelled)) {
                throw new LogicException('Um documento só se anula uma vez.');
            }
            if (array_diff($changed, [...self::CANCEL_FIELDS, ...self::MUTABLE_FIELDS]) !== []) {
                throw new LogicException('Um documento emitido não pode ser alterado.');
            }
        });
        static::deleting(fn () => throw new LogicException('Os documentos emitidos nunca são eliminados.'));
    }

    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class, 'environment' => Environment::class, 'status' => DocumentStatus::class,
            'source_type' => SourceType::class, 'agt_status' => AgtStatus::class, 'issuer' => 'array',
            'document_date' => 'immutable_date', 'issued_at' => 'immutable_datetime', 'agt_checked_at' => 'immutable_datetime',
            'printed_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime',
            'branch_id' => 'integer', 'series_id' => 'integer', 'number' => 'integer', 'customer_id' => 'integer', 'source_id' => 'integer',
            'related_document_id' => 'integer', 'net_total' => 'integer', 'tax_total' => 'integer', 'gross_total' => 'integer',
            'cancelled_by' => 'integer', 'issued_by' => 'integer',
        ];
    }

    /** @return BelongsTo<Series, $this> */
    public function series(): BelongsTo
    {
        return $this->belongsTo(Series::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Document, $this> */
    public function related(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'related_document_id')->withoutGlobalScopes();
    }

    /** @return HasMany<DocumentLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(DocumentLine::class)->orderBy('line_no');
    }

    /**
     * Linhas de recibo deste documento (quando é um recibo).
     *
     * @return HasMany<ReceiptItem, $this>
     */
    public function receiptItems(): HasMany
    {
        return $this->hasMany(ReceiptItem::class, 'receipt_id');
    }

    /** @return BelongsTo<User, $this> */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /** @return BelongsTo<User, $this> */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isValid(): bool
    {
        return $this->status === DocumentStatus::Issued;
    }
}

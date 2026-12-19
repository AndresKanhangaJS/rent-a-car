<?php

namespace App\Modules\Billing\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Valor de um pagamento (Payments) que um recibo liquida numa factura (RN-08). Imutável.
 *
 * @property int $id
 * @property int $receipt_id
 * @property int $invoice_id
 * @property int $payment_entry_id
 * @property int $amount
 * @property-read Document $invoice
 */
#[Table('billing_receipt_items')]
#[Fillable(['receipt_id', 'invoice_id', 'payment_entry_id', 'amount'])]
class ReceiptItem extends Model
{
    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Um recibo emitido não pode ser alterado.'));
        static::deleting(fn () => throw new LogicException('Um recibo emitido nunca é eliminado.'));
    }

    protected function casts(): array
    {
        return ['receipt_id' => 'integer', 'invoice_id' => 'integer', 'payment_entry_id' => 'integer', 'amount' => 'integer'];
    }

    /** @return BelongsTo<Document, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'invoice_id')->withoutGlobalScopes();
    }
}

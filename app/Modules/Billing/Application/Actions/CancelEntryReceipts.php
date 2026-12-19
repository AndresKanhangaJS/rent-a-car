<?php

namespace App\Modules\Billing\Application\Actions;

use App\Modules\Billing\Application\PendingBook;
use App\Modules\Billing\Domain\Enums\DocumentStatus;
use App\Modules\Billing\Domain\Enums\SourceType;
use App\Modules\Billing\Domain\Models\Document;
use App\Modules\Billing\Domain\Models\ReceiptItem;
use App\Modules\Payments\Application\Events\PaymentEntryVoided;
use Illuminate\Validation\ValidationException;

/** RN-08: o pagamento anulado em Payments (mesmo dia) anula o recibo dele, na mesma transacção. */
class CancelEntryReceipts
{
    public function __construct(private readonly PendingBook $pending) {}

    public function handle(PaymentEntryVoided $e): void
    {
        $this->pending->resolve(SourceType::PaymentEntry, $e->entryId);
        $ids = ReceiptItem::query()->where('payment_entry_id', $e->entryId)->pluck('receipt_id')->unique()->all();

        foreach ($ids as $id) {
            $receipt = Document::query()->withoutGlobalScopes()->lockForUpdate()->find((int) $id);
            if ($receipt === null || $receipt->status !== DocumentStatus::Issued) {
                continue;
            }
            if (! $receipt->agt_status->allowsCancel()) {
                throw ValidationException::withMessages(['entry' => "O recibo {$receipt->document_no} já foi comunicado à AGT e não se anula."]);
            }
            $receipt->fill([
                'status' => DocumentStatus::Cancelled, 'cancel_reason' => mb_substr("Pagamento {$e->number} anulado: {$e->reason}", 0, 500),
                'cancelled_at' => now(), 'cancelled_by' => $e->userId,
            ])->save();
            activity('billing')->event('cancelled')->performedOn($receipt)->causedBy($e->userId)
                ->withProperties(['reason' => $receipt->cancel_reason])->log("Documento {$receipt->document_no} anulado");
        }
    }
}

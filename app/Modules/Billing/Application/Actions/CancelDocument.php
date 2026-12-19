<?php

namespace App\Modules\Billing\Application\Actions;

use App\Models\User;
use App\Modules\Billing\Application\PendingBook;
use App\Modules\Billing\Domain\Enums\DocumentStatus;
use App\Modules\Billing\Domain\Enums\DocumentType;
use App\Modules\Billing\Domain\Enums\SourceType;
use App\Modules\Billing\Domain\Models\Document;
use App\Modules\Billing\Domain\Models\ReceiptItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * RF-07 / F6: anula uma factura ou nota de crédito que a AGT ainda não recebeu, com motivo. Recibos anulam-se pelo
 * pagamento (RN-08). Factura com recibos ou notas de crédito válidos não se anula. A factura de contrato anulada volta
 * a «a facturar manualmente» para ser emitida de novo (RN-07).
 */
class CancelDocument
{
    public function __construct(private readonly PendingBook $pending) {}

    public function handle(Document $document, string $reason, User $by): Document
    {
        return DB::transaction(function () use ($document, $reason, $by) {
            $d = Document::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($document->id);

            $problem = match (true) {
                $d->status !== DocumentStatus::Issued => 'Este documento já foi anulado.',
                $d->document_type === DocumentType::Receipt => 'Os recibos anulam-se anulando o pagamento em Pagamentos.',
                ! $d->agt_status->allowsCancel() => 'O documento já foi comunicado à AGT. Emita uma nota de crédito.',
                $d->document_type === DocumentType::Invoice && $this->hasDependants($d) => 'A factura tem recibos ou notas de crédito válidos. Emita uma nota de crédito.',
                default => null,
            };
            if ($problem !== null) {
                throw ValidationException::withMessages(['document' => $problem]);
            }

            $d->fill(['status' => DocumentStatus::Cancelled, 'cancel_reason' => trim($reason), 'cancelled_at' => now(), 'cancelled_by' => $by->id])->save();
            if ($d->document_type === DocumentType::Invoice && $d->source_type === SourceType::Contract) {
                $this->pending->flag(SourceType::Contract, $d->source_id, $d->branch_id, (string) $d->source_reference, "Factura {$d->document_no} anulada. Emita de novo.");
            }
            activity('billing')->event('cancelled')->performedOn($d)->causedBy($by)
                ->withProperties(['reason' => trim($reason)])->log("Documento {$d->document_no} anulado");

            return $d;
        }, 3);
    }

    private function hasDependants(Document $invoice): bool
    {
        $valid = Document::query()->withoutGlobalScopes()->select('id')->where('status', DocumentStatus::Issued);

        return Document::query()->withoutGlobalScopes()->where('related_document_id', $invoice->id)->where('status', DocumentStatus::Issued)->exists()
            || ReceiptItem::query()->where('invoice_id', $invoice->id)->whereIn('receipt_id', $valid)->exists();
    }
}

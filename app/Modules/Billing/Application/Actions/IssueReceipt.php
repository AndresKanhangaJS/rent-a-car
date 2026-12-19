<?php

namespace App\Modules\Billing\Application\Actions;

use App\Modules\Billing\Application\DocumentWriter;
use App\Modules\Billing\Application\PendingBook;
use App\Modules\Billing\Domain\Enums\DocumentStatus;
use App\Modules\Billing\Domain\Enums\DocumentType;
use App\Modules\Billing\Domain\Enums\SourceType;
use App\Modules\Billing\Domain\Exceptions\CannotIssue;
use App\Modules\Billing\Domain\Models\Document;
use App\Modules\Billing\Domain\Models\ReceiptItem;
use App\Modules\Payments\Application\Actions\DocumentBalance;
use App\Modules\Payments\Application\Events\PaymentEntryRecorded;
use App\Modules\Shared\Domain\Money\Amount;

/**
 * Recibos (F4, RN-08): um por pagamento que liquida a factura do contrato, nunca acima do valor em aberto. Corre na
 * transacção de Payments (conta bloqueada) ou na da factura; ordem de bloqueio: conta → factura → série (ADR 003).
 */
class IssueReceipt
{
    public function __construct(
        private readonly DocumentWriter $writer,
        private readonly PendingBook $pending,
        private readonly DocumentBalance $payments,
    ) {}

    public function handle(PaymentEntryRecorded $e): void
    {
        if ($e->contractId === null || ! in_array($e->type, ['payment', 'deposit_applied'], true)) {
            return;
        }
        $invoice = $this->lockInvoice($e->contractId);
        if ($invoice !== null) {
            $this->attempt($invoice, $e->entryId, $e->number, $e->amount, $e->branchId, $e->userId);
        }
    }

    /** Recibos dos adiantamentos já recebidos quando a factura é emitida (F4), até ao valor em aberto. */
    /**
     * @param  array{paid: int, applied: int, entries: list<array{id: int, number: string, type: string, amount: int, branch_id: int}>}|null  $account
     */
    public function advances(Document $invoice, ?array $account, ?int $userId): void
    {
        if ($account === null) {
            return;
        }
        $budget = min($this->open($invoice), $account['paid'] + $account['applied']);
        foreach ($account['entries'] as $entry) {
            if ($budget <= 0) {
                break;
            }
            $amount = min($entry['amount'], $budget);
            if ($this->attempt($invoice, $entry['id'], $entry['number'], $amount, $entry['branch_id'], $userId) !== null) {
                $budget -= $amount;
            }
        }
    }

    /** Repetição a partir de «a facturar manualmente». */
    public function retry(int $entryId, ?int $userId): ?Document
    {
        $entry = $this->payments->entry($entryId) ?? throw new CannotIssue('O pagamento foi anulado ou não existe.');
        if ($entry['contract_id'] !== null) {
            $this->payments->contractEntries($entry['contract_id']); // conta antes da factura (ADR 003)
        }
        $invoice = $entry['contract_id'] === null ? null : $this->lockInvoice($entry['contract_id']);
        if ($invoice === null) {
            throw new CannotIssue('O contrato ainda não tem factura.');
        }

        return $this->issue($invoice, $entry['id'], $entry['number'], $entry['amount'], $entry['branch_id'], $userId);
    }

    /** Valor ainda por liquidar: total menos notas de crédito e recibos válidos. */
    public function open(Document $invoice): int
    {
        $credited = (int) Document::query()->withoutGlobalScopes()->where('related_document_id', $invoice->id)
            ->where('document_type', DocumentType::CreditNote)->where('status', DocumentStatus::Issued)->sum('gross_total');
        $receipted = (int) ReceiptItem::query()->where('invoice_id', $invoice->id)
            ->whereIn('receipt_id', Document::query()->withoutGlobalScopes()->select('id')->where('status', DocumentStatus::Issued))->sum('amount');

        return $invoice->gross_total - $credited - $receipted;
    }

    private function attempt(Document $invoice, int $entryId, string $number, int $amount, int $branchId, ?int $userId): ?Document
    {
        try {
            $receipt = $this->issue($invoice, $entryId, $number, $amount, $branchId, $userId);
            $this->pending->resolve(SourceType::PaymentEntry, $entryId);

            return $receipt;
        } catch (CannotIssue $x) {
            $this->pending->flag(SourceType::PaymentEntry, $entryId, $branchId, $number, $x->getMessage());

            return null;
        }
    }

    private function issue(Document $invoice, int $entryId, string $number, int $amount, int $branchId, ?int $userId): ?Document
    {
        $amount = min($amount, $this->open($invoice));
        $done = ReceiptItem::query()->where('payment_entry_id', $entryId)
            ->whereIn('receipt_id', Document::query()->withoutGlobalScopes()->select('id')->where('status', DocumentStatus::Issued))->exists();
        if ($amount <= 0 || $done) {
            return null;
        }
        // Imposto proporcional ao da factura `[validar com a especificação técnica]`.
        $tax = Amount::mulDiv($amount, $invoice->tax_total, $invoice->gross_total);

        $receipt = $this->writer->issue([
            'type' => DocumentType::Receipt, 'branch_id' => $branchId, 'currency' => $invoice->currency,
            'customer' => $invoice->only(['customer_id', 'customer_type', 'customer_nif', 'customer_name', 'customer_address']),
            'source_type' => SourceType::PaymentEntry, 'source_id' => $entryId, 'source_reference' => $number,
            'related_document_id' => $invoice->id, 'issued_by' => $userId,
            'totals' => ['net' => $amount - $tax, 'tax' => $tax, 'gross' => $amount],
        ]);
        ReceiptItem::query()->create(['receipt_id' => $receipt->id, 'invoice_id' => $invoice->id, 'payment_entry_id' => $entryId, 'amount' => $amount]);

        return $receipt;
    }

    private function lockInvoice(int $contractId): ?Document
    {
        $id = Document::query()->withoutGlobalScopes()->where('source_type', SourceType::Contract)->where('source_id', $contractId)
            ->where('document_type', DocumentType::Invoice)->where('status', DocumentStatus::Issued)->value('id');

        return $id === null ? null : Document::query()->withoutGlobalScopes()->lockForUpdate()->find((int) $id);
    }
}

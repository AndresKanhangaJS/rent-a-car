<?php

namespace App\Modules\Billing\Application\Actions;

use App\Modules\Billing\Application\CustomerSnapshot;
use App\Modules\Billing\Application\DocumentWriter;
use App\Modules\Billing\Application\PendingBook;
use App\Modules\Billing\Domain\Enums\DocumentStatus;
use App\Modules\Billing\Domain\Enums\DocumentType;
use App\Modules\Billing\Domain\Enums\SourceType;
use App\Modules\Billing\Domain\Exceptions\CannotIssue;
use App\Modules\Billing\Domain\Models\Document;
use App\Modules\Billing\Domain\Models\TaxExemption;
use App\Modules\Payments\Application\Actions\DocumentBalance;
use App\Modules\Rentals\Application\Actions\RentalRecords;
use App\Modules\Rentals\Application\Events\RentalAmountDue;

/**
 * RF-03 / F4: factura do contrato no fecho, com as linhas do apuramento (impostos já calculados por Preços na data de
 * levantamento, RN-04), seguida dos recibos dos adiantamentos. Corre na transacção do fecho, depois de Payments
 * (contrato → conta → factura → série, ADR 003). O que falta vai para «a facturar manualmente» sem impedir o fecho.
 */
class IssueContractInvoice
{
    public function __construct(
        private readonly RentalRecords $rentals,
        private readonly CustomerSnapshot $customers,
        private readonly DocumentWriter $writer,
        private readonly PendingBook $pending,
        private readonly IssueReceipt $receipts,
        private readonly DocumentBalance $payments,
    ) {}

    public function handle(RentalAmountDue $e): void
    {
        if ($e->final) {
            $this->attempt($e->contractId, $e->branchId, $e->number, null);
        }
    }

    public function attempt(int $contractId, int $branchId, string $reference, ?int $userId): ?Document
    {
        try {
            $invoice = $this->issue($contractId, $branchId, $userId);
            $this->pending->resolve(SourceType::Contract, $contractId);

            return $invoice;
        } catch (CannotIssue $x) {
            $this->pending->flag(SourceType::Contract, $contractId, $branchId, $reference, $x->getMessage());

            return null;
        }
    }

    public function issue(int $contractId, int $branchId, ?int $userId): ?Document
    {
        // Conta do contrato primeiro (ADR 003): serializa emissões repetidas e os pagamentos simultâneos.
        $this->payments->contractEntries($contractId);
        // RN-07: uma factura válida por contrato.
        $existing = Document::query()->withoutGlobalScopes()->where('source_type', SourceType::Contract)->where('source_id', $contractId)
            ->where('document_type', DocumentType::Invoice)->where('status', DocumentStatus::Issued)->first();
        if ($existing !== null) {
            return $existing;
        }

        $c = $this->rentals->handle($contractId, $branchId) ?? throw new CannotIssue('O contrato não está fechado.');
        if ($c['total'] <= 0) {
            return null;
        }
        $customer = $this->customers->for($c['customer_id']);
        $today = now('Africa/Luanda')->toDateString();

        $lines = [];
        foreach ($c['lines'] as $l) {
            $gross = (int) ($l['gross'] ?? 0);
            $net = (int) ($l['net'] ?? 0);
            $tax = (int) ($l['tax'] ?? 0);
            if ($gross < 0 || $net < 0 || $tax < 0) {
                throw new CannotIssue('O apuramento tem linhas com valor negativo; a factura com descontos ainda não está disponível.');
            }
            if ($gross === 0) {
                continue;
            }
            $rate = (int) ($l['tax_rate_bp'] ?? 0);
            $code = isset($l['tax_code']) ? (string) $l['tax_code'] : null;
            $exemption = null;
            if ($rate === 0) {
                $exemption = $code === null ? null : TaxExemption::inForce($code, $today);
                if ($exemption === null) {
                    throw new CannotIssue('Falta o motivo de isenção do imposto '.($code ?? '(sem código)').'.');
                }
            }
            $quantity = max(1, (int) ($l['quantity'] ?? 1));
            $lines[] = [
                'description' => mb_substr((string) ($l['description'] ?? ''), 0, 255), 'quantity' => $quantity,
                // Preço unitário sem imposto, arredondado half-up `[validar]`; os totais vêm das linhas.
                'unit_price' => intdiv(2 * $net + $quantity, 2 * $quantity),
                'net' => $net, 'tax_code' => $code, 'tax_rate_bp' => $rate, 'tax_amount' => $tax, 'gross' => $gross,
                'exemption_code' => $exemption?->code, 'exemption_reason' => $exemption?->description,
            ];
        }
        if ($lines === [] || array_sum(array_column($lines, 'gross')) !== $c['total']) {
            throw new CannotIssue('Os totais do contrato não conferem com as linhas do apuramento.');
        }

        $invoice = $this->writer->issue([
            'type' => DocumentType::Invoice, 'branch_id' => $c['branch_id'], 'currency' => $c['currency'], 'customer' => $customer,
            'source_type' => SourceType::Contract, 'source_id' => $contractId, 'source_reference' => $c['number'], 'issued_by' => $userId,
        ], $lines);
        $this->receipts->advances($invoice, $this->payments->contractEntries($contractId), $userId);

        return $invoice;
    }
}

<?php

namespace App\Modules\Billing\Application\Actions;

use App\Models\User;
use App\Modules\Billing\Application\DocumentWriter;
use App\Modules\Billing\Domain\Enums\DocumentStatus;
use App\Modules\Billing\Domain\Enums\DocumentType;
use App\Modules\Billing\Domain\Enums\SourceType;
use App\Modules\Billing\Domain\Exceptions\CannotIssue;
use App\Modules\Billing\Domain\Models\Document;
use App\Modules\Billing\Domain\Models\DocumentLine;
use App\Modules\Shared\Domain\Money\Amount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * RF-06 / F5 / RN-06: nota de crédito total ou parcial de uma factura, por linha, com motivo. Bloqueia a factura e
 * depois a série (ADR 003). Os dados do cliente são os da factura.
 */
class IssueCreditNote
{
    public function __construct(private readonly DocumentWriter $writer) {}

    /**
     * @param  array<int, int>  $amounts  valor bruto a creditar por id de linha da factura
     */
    public function handle(Document $invoice, string $reason, array $amounts, User $by): Document
    {
        return DB::transaction(function () use ($invoice, $reason, $amounts, $by) {
            $inv = Document::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($invoice->id);
            if ($inv->document_type !== DocumentType::Invoice || $inv->status !== DocumentStatus::Issued) {
                self::fail('document', 'Só se emitem notas de crédito sobre facturas válidas.');
            }

            $lines = $inv->lines()->get()->keyBy('id');
            $credited = DocumentLine::query()->whereIn('origin_line_id', $lines->keys())
                ->whereIn('document_id', Document::query()->withoutGlobalScopes()->select('id')->where('status', DocumentStatus::Issued))
                ->groupBy('origin_line_id')->pluck(DB::raw('sum(gross)'), 'origin_line_id')->map(fn ($v) => (int) $v);

            $out = [];
            foreach ($amounts as $lineId => $amount) {
                if ($amount <= 0) {
                    continue;
                }
                /** @var DocumentLine|null $line */
                $line = $lines->get($lineId) ?? self::fail('lines', 'A linha indicada não pertence a esta factura.');
                if ($amount > $line->gross - (int) ($credited[$line->id] ?? 0)) {
                    self::fail("lines.{$lineId}", 'O valor a creditar excede o valor ainda disponível nesta linha.');
                }
                $net = $line->tax_rate_bp > 0 ? Amount::mulDiv($amount, 10_000, 10_000 + $line->tax_rate_bp) : $amount;
                $out[] = [
                    'description' => mb_substr('Crédito: '.$line->description, 0, 255), 'quantity' => 1, 'unit_price' => $net,
                    'net' => $net, 'tax_code' => $line->tax_code, 'tax_rate_bp' => $line->tax_rate_bp, 'tax_amount' => $amount - $net,
                    'gross' => $amount, 'exemption_code' => $line->exemption_code, 'exemption_reason' => $line->exemption_reason,
                    'origin_line_id' => $line->id,
                ];
            }
            if ($out === []) {
                self::fail('lines', 'Indique pelo menos uma linha a creditar.');
            }

            try {
                return $this->writer->issue([
                    'type' => DocumentType::CreditNote, 'branch_id' => $inv->branch_id, 'currency' => $inv->currency,
                    'customer' => $inv->only(['customer_id', 'customer_type', 'customer_nif', 'customer_name', 'customer_address']),
                    'source_type' => SourceType::Document, 'source_id' => $inv->id, 'source_reference' => $inv->document_no,
                    'related_document_id' => $inv->id, 'reason' => trim($reason), 'issued_by' => $by->id,
                ], $out);
            } catch (CannotIssue $x) {
                self::fail('document', $x->getMessage());
            }
        }, 3);
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}

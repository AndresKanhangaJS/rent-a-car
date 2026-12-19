<?php

namespace App\Modules\Billing\Application;

use App\Modules\Billing\Domain\Enums\AgtStatus;
use App\Modules\Billing\Domain\Enums\DocumentStatus;
use App\Modules\Billing\Domain\Enums\DocumentType;
use App\Modules\Billing\Domain\Enums\Environment;
use App\Modules\Billing\Domain\Enums\SeriesStatus;
use App\Modules\Billing\Domain\Enums\SourceType;
use App\Modules\Billing\Domain\Exceptions\CannotIssue;
use App\Modules\Billing\Domain\Models\Document;
use App\Modules\Billing\Domain\Models\Issuer;
use App\Modules\Billing\Domain\Models\Series;
use App\Modules\Billing\Infrastructure\DocumentSigner;
use Carbon\CarbonImmutable;

/**
 * Emissão (RN-01 a RN-05): bloqueia a série, atribui o número seguinte, assina e encadeia, grava o documento com o
 * snapshot e as linhas. Chamar dentro de transacção; a série é o último recurso bloqueado (ADR 003). Tudo o que pode
 * impedir a emissão é verificado antes de gravar, por isso um `CannotIssue` não deixa nada a meio.
 */
class DocumentWriter
{
    public const string CURRENCY = 'AOA';

    private const string TZ = 'Africa/Luanda';

    public function __construct(private readonly DocumentSigner $signer) {}

    /**
     * @param  array{type: DocumentType, branch_id: int, customer: array{customer_id: int, customer_type: string, customer_nif: string|null, customer_name: string, customer_address: string|null}, currency: string, source_type: SourceType, source_id: int, source_reference?: string|null, related_document_id?: int|null, reason?: string|null, issued_by?: int|null, totals?: array{net: int, tax: int, gross: int}}  $header
     * @param  list<array{description: string, quantity: int, unit_price: int, net: int, tax_code: string|null, tax_rate_bp: int, tax_amount: int, gross: int, exemption_code?: string|null, exemption_reason?: string|null, origin_line_id?: int|null}>  $lines
     */
    public function issue(array $header, array $lines = []): Document
    {
        $environment = Environment::current();
        if ($environment === Environment::Production && ! config('billing.agt_enabled')) {
            throw new CannotIssue('A facturação em produção está desligada até à certificação do software (ADR 007).');
        }
        $issuer = Issuer::current() ?? throw new CannotIssue('Configure os dados do emitente em Facturação.');
        if ($header['currency'] !== self::CURRENCY) {
            throw new CannotIssue('Documentos fiscais só em AOA nesta fase.');
        }

        $net = $header['totals']['net'] ?? array_sum(array_column($lines, 'net'));
        $tax = $header['totals']['tax'] ?? array_sum(array_column($lines, 'tax_amount'));
        $gross = $header['totals']['gross'] ?? array_sum(array_column($lines, 'gross'));
        if ($gross <= 0 || $gross !== $net + $tax) {
            throw new CannotIssue('Os totais do documento não conferem.');
        }

        $now = CarbonImmutable::now('UTC');
        $series = $this->lockSeries($header['branch_id'], $header['type'], (int) $now->setTimezone(self::TZ)->format('Y'), $environment);
        if ($series->last_issued_at !== null && $now->lessThan($series->last_issued_at)) {
            throw new CannotIssue('A data do sistema é anterior à do último documento da série. Contacte o suporte técnico.');
        }

        $number = $series->last_number + 1;
        $documentNo = "{$header['type']->value} {$series->code}/{$number}";
        $local = $now->setTimezone(self::TZ);
        $hash = $this->signer->sign(DocumentSigner::message([
            'document_date' => $local->toDateString(), 'issued_at' => $local->format('Y-m-d\TH:i:s'),
            'document_no' => $documentNo, 'gross_total' => self::decimal($gross), 'previous_hash' => $series->last_hash,
        ]));

        $document = Document::query()->create([
            ...$header['customer'],
            'branch_id' => $header['branch_id'], 'series_id' => $series->id, 'document_type' => $header['type'], 'number' => $number,
            'document_no' => $documentNo, 'environment' => $environment, 'document_date' => $local->toDateString(), 'issued_at' => $now,
            'status' => DocumentStatus::Issued, 'issuer' => $issuer->snapshot(), 'currency' => $header['currency'],
            'net_total' => $net, 'tax_total' => $tax, 'gross_total' => $gross,
            'hash' => $hash, 'previous_hash' => $series->last_hash, 'hash_control' => $this->signer->keyVersion(),
            'source_type' => $header['source_type'], 'source_id' => $header['source_id'], 'source_reference' => $header['source_reference'] ?? null,
            'related_document_id' => $header['related_document_id'] ?? null, 'reason' => $header['reason'] ?? null,
            'agt_status' => config('billing.agt_enabled') ? AgtStatus::NotSent : AgtStatus::NotApplicable,
            'issued_by' => $header['issued_by'] ?? null,
        ]);
        foreach ($lines as $i => $line) {
            $document->lines()->create([...$line, 'line_no' => $i + 1]);
        }
        $series->fill(['last_number' => $number, 'last_hash' => $hash, 'last_issued_at' => $now])->save();

        activity('billing')->event('issued')->performedOn($document)->causedBy($header['issued_by'] ?? null)
            ->withProperties(['document_no' => $documentNo, 'gross_total' => $gross, 'source' => $header['source_type']->value.':'.$header['source_id']])
            ->log("Documento {$documentNo} emitido");

        return $document;
    }

    /** Unidades mínimas → «1234.56» (AOA, 2 casas) para a mensagem assinada. */
    public static function decimal(int $minor): string
    {
        return intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    private function lockSeries(int $branchId, DocumentType $type, int $year, Environment $environment): Series
    {
        // Sem FOR UPDATE na pesquisa (gap lock num valor inexistente); bloqueia-se pela chave (ADR 003).
        $id = Series::query()->withoutGlobalScopes()->where('branch_id', $branchId)->where('document_type', $type)
            ->where('year', $year)->where('environment', $environment)->where('status', SeriesStatus::Active)->value('id');
        $series = $id === null ? null : Series::query()->withoutGlobalScopes()->lockForUpdate()->find((int) $id);
        if ($series === null || $series->status !== SeriesStatus::Active) {
            throw new CannotIssue("Não existe série activa de {$type->label()} para {$year} nesta delegação.");
        }

        return $series;
    }
}

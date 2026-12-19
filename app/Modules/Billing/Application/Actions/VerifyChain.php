<?php

namespace App\Modules\Billing\Application\Actions;

use App\Modules\Billing\Application\DocumentWriter;
use App\Modules\Billing\Domain\Models\Document;
use App\Modules\Billing\Domain\Models\Series;
use App\Modules\Billing\Infrastructure\DocumentSigner;

/** RF-09 / CA-13: confere o encadeamento e a assinatura de todos os documentos de uma série, por ordem. */
class VerifyChain
{
    public function __construct(private readonly DocumentSigner $signer) {}

    /** @return array{checked: int, invalid: string|null} */
    public function handle(Series $series): array
    {
        $previous = null;
        $checked = 0;
        $expected = 1;
        foreach (Document::query()->withoutGlobalScopes()->where('series_id', $series->id)->lazyById(500) as $d) {
            $local = $d->issued_at->setTimezone('Africa/Luanda');
            $message = DocumentSigner::message([
                'document_date' => $d->document_date->toDateString(), 'issued_at' => $local->format('Y-m-d\TH:i:s'),
                'document_no' => $d->document_no, 'gross_total' => DocumentWriter::decimal($d->gross_total), 'previous_hash' => $previous,
            ]);
            if ($d->number !== $expected || $d->previous_hash !== $previous || ! $this->signer->verify($message, $d->hash)) {
                return ['checked' => $checked, 'invalid' => $d->document_no];
            }
            $previous = $d->hash;
            $expected++;
            $checked++;
        }

        return ['checked' => $checked, 'invalid' => $previous === $series->last_hash && $checked === $series->last_number ? null : "{$series->code} (último documento)"];
    }
}

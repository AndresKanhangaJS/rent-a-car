<?php

namespace App\Modules\Billing\Infrastructure;

use App\Modules\Billing\Application\DocumentWriter;
use App\Modules\Billing\Domain\Models\Document;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Código QR da representação impressa (DE 683/25). Conteúdo provisório até à especificação técnica da AGT (F2):
 * NIF do emitente, NIF do cliente, número, data, total e excerto do hash `[validar conteúdo e formato]`.
 */
class QrCode
{
    public static function content(Document $d): string
    {
        return implode('*', [
            'A:'.($d->issuer['nif'] ?? ''), 'B:'.($d->customer_nif ?? 'CF'), 'C:'.$d->document_type->value, 'D:'.$d->document_no,
            'E:'.$d->document_date->format('Ymd'), 'F:'.DocumentWriter::decimal($d->gross_total), 'G:'.self::hashExcerpt($d->hash),
        ]);
    }

    public static function svg(Document $d): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(160, 1), new SvgImageBackEnd)))->writeString(self::content($d));

        return trim(substr($svg, (int) strpos($svg, "\n") + 1));
    }

    /** 1.º, 11.º, 21.º e 31.º caracteres do hash `[validar]`. */
    public static function hashExcerpt(string $hash): string
    {
        return implode('', array_map(fn (int $i) => $hash[$i] ?? '', [0, 10, 20, 30]));
    }
}

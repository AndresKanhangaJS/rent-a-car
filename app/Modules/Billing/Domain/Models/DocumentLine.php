<?php

namespace App\Modules\Billing\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Linha de documento (RN-01, RN-03): cópia dos valores e das taxas no momento da emissão. Imutável.
 *
 * @property int $id
 * @property int $document_id
 * @property int $line_no
 * @property string $description
 * @property int $quantity
 * @property int $unit_price
 * @property int $net
 * @property string|null $tax_code
 * @property int $tax_rate_bp
 * @property int $tax_amount
 * @property int $gross
 * @property string|null $exemption_code
 * @property string|null $exemption_reason
 * @property int|null $origin_line_id
 */
#[Table('billing_document_lines')]
#[Fillable(['document_id', 'line_no', 'description', 'quantity', 'unit_price', 'net', 'tax_code', 'tax_rate_bp', 'tax_amount', 'gross', 'exemption_code', 'exemption_reason', 'origin_line_id'])]
class DocumentLine extends Model
{
    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('As linhas de um documento emitido não podem ser alteradas.'));
        static::deleting(fn () => throw new LogicException('As linhas de um documento emitido nunca são eliminadas.'));
    }

    protected function casts(): array
    {
        return [
            'document_id' => 'integer', 'line_no' => 'integer', 'quantity' => 'integer', 'unit_price' => 'integer', 'net' => 'integer',
            'tax_rate_bp' => 'integer', 'tax_amount' => 'integer', 'gross' => 'integer', 'origin_line_id' => 'integer',
        ];
    }
}

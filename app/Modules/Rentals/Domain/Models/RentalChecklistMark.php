<?php

namespace App\Modules\Rentals\Domain\Models;

use App\Modules\Rentals\Domain\Enums\ChecklistStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Item da lista de verificação na entrega ou na devolução (C11). Chave composta: insere-se e lê-se; a avaliação (C27)
 * actualiza por query com as três colunas da chave, nunca com save().
 *
 * @property int $contract_id
 * @property int $item_id
 * @property string $stage
 * @property bool $present
 * @property string|null $note
 * @property int|null $amount
 * @property ChecklistStatus|null $status
 */
#[Fillable(['contract_id', 'item_id', 'stage', 'present', 'note', 'amount', 'status', 'assessed_by', 'assessed_at'])]
class RentalChecklistMark extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'contract_id';

    protected $table = 'rental_checklists';

    protected function casts(): array
    {
        return ['present' => 'boolean', 'amount' => 'integer', 'item_id' => 'integer', 'status' => ChecklistStatus::class, 'assessed_at' => 'immutable_datetime'];
    }
}

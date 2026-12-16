<?php

namespace App\Modules\Rentals\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Item da lista de verificação na entrega ou na devolução (C11). Chave composta: só se insere e lê (sem actualizações por chave). */
#[Fillable(['contract_id', 'item_id', 'stage', 'present', 'note', 'amount'])]
class RentalChecklistMark extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'contract_id';

    protected $table = 'rental_checklists';

    protected function casts(): array
    {
        return ['present' => 'boolean', 'amount' => 'integer', 'item_id' => 'integer'];
    }
}

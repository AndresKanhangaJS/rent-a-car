<?php

namespace App\Modules\Rentals\Domain\Models;

use App\Modules\Organization\Domain\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Valor por ¼ de depósito em falta, por delegação e categoria (C1), com a sua moeda (C28).
 * Chave composta: substitui-se em bloco (SaveRentalSettings), alterações auditadas nessa Action.
 *
 * @property int $branch_id
 * @property int $category_id
 * @property int $quarter_amount
 * @property string $currency
 */
#[Fillable(['branch_id', 'category_id', 'quarter_amount', 'currency'])]
class BranchFuelRate extends Model
{
    use BelongsToBranch;

    public $incrementing = false;

    protected $primaryKey = 'branch_id';

    protected $table = 'branch_rental_fuel_rates';

    protected function casts(): array
    {
        return ['category_id' => 'integer', 'quarter_amount' => 'integer'];
    }
}

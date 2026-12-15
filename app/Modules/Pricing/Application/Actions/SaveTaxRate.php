<?php

namespace App\Modules\Pricing\Application\Actions;

use App\Modules\Pricing\Domain\Models\TaxRate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/** RF-06: taxas de imposto (sede). Uma nova taxa para o mesmo código entra em vigor numa nova data (ADR 006). */
class SaveTaxRate
{
    /**
     * @param  array<string, mixed>  $data  validado
     */
    public function handle(array $data, ?TaxRate $rate = null): TaxRate
    {
        try {
            $rate ??= new TaxRate;
            $rate->fill($data)->save();

            return $rate;
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['valid_from' => 'Já existe uma taxa com este código a partir desta data.']);
        }
    }
}

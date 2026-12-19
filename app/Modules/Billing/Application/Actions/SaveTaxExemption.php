<?php

namespace App\Modules\Billing\Application\Actions;

use App\Modules\Billing\Domain\Models\TaxExemption;

/** RF-13 / F9: motivo de isenção com vigência, ligado a um código de imposto de Preços com taxa 0. */
class SaveTaxExemption
{
    /** @param array<string, mixed> $data */
    public function handle(?TaxExemption $exemption, array $data): TaxExemption
    {
        $exemption ??= new TaxExemption;
        $exemption->fill($data)->save();

        return $exemption;
    }
}

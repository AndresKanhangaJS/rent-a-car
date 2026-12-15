<?php

namespace App\Modules\Pricing\Application\Actions;

use App\Modules\Pricing\Domain\Enums\AgreementMode;
use App\Modules\Pricing\Domain\Models\CorporateAgreement;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/** RF-07: acordos corporativos. Delegação e cliente imutáveis. */
class SaveCorporateAgreement
{
    /**
     * @param  array<string, mixed>  $data  validado
     */
    public function handle(array $data, ?CorporateAgreement $agreement = null): CorporateAgreement
    {
        $discount = ($data['mode'] ?? null) === AgreementMode::Discount->value;
        $data['discount_bp'] = $discount ? $data['discount_bp'] : null;
        $data['rate_plan_id'] = $discount ? null : $data['rate_plan_id'];
        $data['discount_includes_extras'] = $discount && ($data['discount_includes_extras'] ?? false);
        if ($data['unlimited_km'] ?? false) {
            $data['km_included_per_day'] = null;
        }

        try {
            $agreement ??= new CorporateAgreement(['branch_id' => (int) $data['branch_id'], 'customer_id' => (int) $data['customer_id'], 'currency' => $data['currency'] ?? 'AOA']);
            unset($data['branch_id'], $data['customer_id'], $data['currency']);
            if ($agreement->exists) {
                unset($data['code']);
            }
            $agreement->fill($data)->save();

            return $agreement;
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'Já existe um acordo com este código nesta delegação.']);
        }
    }
}

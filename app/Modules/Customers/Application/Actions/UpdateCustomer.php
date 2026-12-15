<?php

namespace App\Modules\Customers\Application\Actions;

use App\Modules\Customers\Application\CustomerRules;
use App\Modules\Customers\Domain\Models\Customer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * RF-01 / RF-02: edição. Tipo e delegação são imutáveis (RN-01, D1); estado só por bloqueio/desactivação.
 * Com `$fiscalOnly`, só os dados fiscais (Financeiro — §9).
 */
class UpdateCustomer
{
    private const array CUSTOMER_FIELDS = ['name', 'nif', 'email', 'phone', 'address', 'city', 'province', 'country', 'marketing_consent', 'notes'];

    /**
     * @param  array<string, mixed>  $data  validado
     */
    public function handle(Customer $customer, array $data, bool $fiscalOnly = false): Customer
    {
        try {
            return DB::transaction(function () use ($customer, $data, $fiscalOnly) {
                $fields = Arr::only($data, $fiscalOnly ? CustomerRules::FISCAL : self::CUSTOMER_FIELDS);

                if (array_key_exists('nif', $fields)) {
                    $fields['nif_normalized'] = Customer::normalizeCode($fields['nif']);
                }
                if (array_key_exists('phone', $fields)) {
                    $fields['phone_normalized'] = Customer::normalizePhone((string) $fields['phone']);
                }
                if (array_key_exists('marketing_consent', $fields) && (bool) $fields['marketing_consent'] !== $customer->marketing_consent) {
                    $fields['marketing_consent_at'] = now(); // RN-12
                }

                $customer->update($fields);

                if ($fiscalOnly) {
                    return $customer;
                }

                if ($customer->isIndividual()) {
                    $individual = Arr::only($data, ['birth_date', 'nationality', 'id_document_type', 'id_document_number', 'id_document_country', 'id_document_expires_on']);
                    $individual['id_document_number_normalized'] = Customer::normalizeCode((string) $data['id_document_number']);
                    $customer->individual?->update($individual);
                } else {
                    $customer->company?->update(Arr::only($data, ['trade_name', 'contact_name', 'contact_phone', 'contact_email']));
                }

                return $customer;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw CustomerRules::fromUniqueViolation($e);
        }
    }
}

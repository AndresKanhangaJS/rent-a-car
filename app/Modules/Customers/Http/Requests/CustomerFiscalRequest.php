<?php

namespace App\Modules\Customers\Http\Requests;

use App\Modules\Customers\Application\CustomerRules;
use App\Modules\Customers\Domain\Enums\CustomerType;
use App\Modules\Customers\Domain\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;

/** Dados fiscais (NIF, morada, denominação) — Financeiro e quem edita clientes (§9). */
class CustomerFiscalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer && ($this->user()?->can('updateFiscal', $customer) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->replace(CustomerRules::normalize($this->only(CustomerRules::FISCAL)));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Customer $customer */
        $customer = $this->route('customer');

        return CustomerRules::fiscalRules($customer->branch_id, $customer->type === CustomerType::Company, $customer);
    }

    public function messages(): array
    {
        return CustomerRules::messages();
    }

    public function attributes(): array
    {
        return CustomerRules::attributes();
    }
}

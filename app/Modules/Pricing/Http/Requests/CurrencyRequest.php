<?php

namespace App\Modules\Pricing\Http\Requests;

use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Pricing\Domain\Models\Currency;

class CurrencyRequest extends PricingRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::PricingCurrenciesManage->value) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->upperIfPresent('code');
        $this->merge(['is_active' => $this->boolean('is_active', true)]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = ! $this->route('currency') instanceof Currency;

        return [
            'code' => $creating ? ['required', 'string', 'regex:/^[A-Z]{3}$/', 'unique:currencies,code'] : ['prohibited'],
            'name' => ['required', 'string', 'max:60'],
            'symbol' => ['required', 'string', 'max:10'],
            // Imutável: os valores gravados estão na unidade mínima desta moeda.
            'decimals' => $creating ? ['required', 'integer', 'min:0', 'max:3'] : ['prohibited'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return ['code.regex' => 'Código ISO 4217 de 3 letras (ex.: USD).', 'code.unique' => 'Esta moeda já está registada.'];
    }

    public function attributes(): array
    {
        return ['code' => 'código', 'name' => 'nome', 'symbol' => 'símbolo', 'decimals' => 'casas decimais'];
    }
}

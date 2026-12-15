<?php

namespace App\Modules\Pricing\Http\Requests;

use App\Modules\Pricing\Domain\Enums\ChargeUnit;
use App\Modules\Pricing\Domain\Models\Extra;
use App\Modules\Shared\Domain\Money\Amount;
use Illuminate\Validation\Rule;

class ExtraRequest extends PricingRequest
{
    public function authorize(): bool
    {
        $extra = $this->route('extra');

        return $extra instanceof Extra
            ? $this->user()?->can('update', $extra) ?? false
            : $this->user()?->can('create', Extra::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->upperIfPresent('code', 'currency');
        $decimals = $this->decimalsOf(is_string($this->input('currency')) ? mb_strtoupper($this->input('currency')) : null);
        $this->merge([
            'tax_code' => self::nullable(self::upper($this->input('tax_code'))),
            'amount' => self::money($this->input('amount'), $decimals),
            'max_amount' => self::money($this->input('max_amount'), $decimals),
            'max_quantity' => self::nullable($this->input('max_quantity')) ?? 1,
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = ! $this->route('extra') instanceof Extra;

        return [
            'branch_id' => $creating ? $this->branchRules() : ['prohibited'],
            'code' => $creating ? ['required', 'string', 'regex:'.self::CODE] : ['prohibited'],
            'name' => ['required', 'string', 'max:120'],
            'charge_unit' => ['required', Rule::enum(ChargeUnit::class)],
            'currency' => $this->activeCurrencyRules(),
            'amount' => ['required', 'integer', 'min:0', 'max:'.Amount::MAX],
            'max_amount' => ['nullable', 'integer', 'min:0', 'max:'.Amount::MAX],
            'max_quantity' => ['integer', 'min:1', 'max:99'],
            'tax_code' => ['nullable', 'string', Rule::exists('tax_rates', 'code')],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return ['code.regex' => 'Use só letras, números e hífen (máx. 20).', 'amount.integer' => 'Valor inválido.', 'max_amount.integer' => 'Valor inválido.'];
    }

    public function attributes(): array
    {
        return ['branch_id' => 'delegação', 'code' => 'código', 'name' => 'nome', 'charge_unit' => 'cobrança', 'currency' => 'moeda', 'amount' => 'valor', 'max_amount' => 'valor máximo', 'max_quantity' => 'quantidade máxima', 'tax_code' => 'imposto'];
    }
}

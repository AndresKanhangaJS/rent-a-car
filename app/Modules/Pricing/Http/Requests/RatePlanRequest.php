<?php

namespace App\Modules\Pricing\Http\Requests;

use App\Modules\Pricing\Domain\Models\RatePlan;
use Illuminate\Validation\Rule;

class RatePlanRequest extends PricingRequest
{
    public function authorize(): bool
    {
        $plan = $this->route('ratePlan');

        return $plan instanceof RatePlan
            ? $this->user()?->can('update', $plan) ?? false
            : $this->user()?->can('create', RatePlan::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->upperIfPresent('code', 'currency', 'tax_code');
        $this->merge([
            'valid_to' => self::nullable($this->input('valid_to')),
            'min_hours' => self::nullable($this->input('min_hours')),
            'max_hours' => self::nullable($this->input('max_hours')),
            'notes' => self::nullable($this->input('notes')),
            'prices_include_tax' => $this->boolean('prices_include_tax'),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = ! $this->route('ratePlan') instanceof RatePlan;

        return [
            'branch_id' => $creating ? $this->branchRules() : ['prohibited'],
            'code' => $creating ? ['required', 'string', 'regex:'.self::CODE] : ['prohibited'],
            'currency' => $creating ? $this->activeCurrencyRules() : ['prohibited'],
            'name' => ['required', 'string', 'max:120'],
            'prices_include_tax' => ['boolean'],
            'tax_code' => ['required', 'string', Rule::exists('tax_rates', 'code')],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'min_hours' => ['nullable', 'integer', 'min:1', 'max:876000'],
            'max_hours' => ['nullable', 'integer', 'min:1', 'max:876000', 'gte:min_hours'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return ['code.regex' => 'Use só letras, números e hífen (máx. 20).', 'tax_code.exists' => 'Taxa de imposto inexistente.'];
    }

    public function attributes(): array
    {
        return [
            'branch_id' => 'delegação', 'code' => 'código', 'currency' => 'moeda', 'name' => 'nome', 'tax_code' => 'imposto',
            'valid_from' => 'início da vigência', 'valid_to' => 'fim da vigência', 'min_hours' => 'duração mínima', 'max_hours' => 'duração máxima', 'notes' => 'observações',
        ];
    }
}

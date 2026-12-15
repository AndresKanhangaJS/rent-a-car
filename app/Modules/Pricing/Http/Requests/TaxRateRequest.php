<?php

namespace App\Modules\Pricing\Http\Requests;

use App\Modules\Identity\Domain\Enums\Permission;

class TaxRateRequest extends PricingRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::PricingTaxesManage->value) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->upperIfPresent('code');
        $this->merge([
            'rate_bp' => self::percent($this->input('rate')),
            'valid_to' => self::nullable($this->input('valid_to')),
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'regex:'.self::CODE],
            'name' => ['required', 'string', 'max:120'],
            'rate_bp' => ['required', 'integer', 'min:0', 'max:10000'],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return ['code.regex' => 'Use só letras, números e hífen (máx. 20).', 'rate_bp.integer' => 'Taxa inválida (ex.: 14 ou 7,5).', 'rate_bp.required' => 'Indique a taxa.'];
    }

    public function attributes(): array
    {
        return ['code' => 'código', 'name' => 'nome', 'rate_bp' => 'taxa', 'valid_from' => 'início', 'valid_to' => 'fim'];
    }
}

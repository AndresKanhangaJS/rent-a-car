<?php

namespace App\Modules\Pricing\Http\Requests;

use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Pricing\Domain\Models\TaxRate;

class TaxRateRequest extends PricingRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::PricingTaxesManage->value) ?? false;
    }

    private function creating(): bool
    {
        return $this->route('taxRate') === null;
    }

    protected function prepareForValidation(): void
    {
        $this->upperIfPresent('code');
        if ($this->has('rate')) {
            $this->merge(['rate_bp' => self::percent($this->input('rate'))]);
        }
        $this->merge([
            'valid_to' => self::nullable($this->input('valid_to')),
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Código, taxa e início não mudam depois de criada: uma nova taxa entra em vigor numa nova data (ADR 006).
            'code' => $this->creating() ? ['required', 'string', 'regex:'.self::CODE] : ['prohibited'],
            'name' => ['required', 'string', 'max:120'],
            'rate_bp' => $this->creating() ? ['required', 'integer', 'min:0', 'max:10000'] : ['prohibited'],
            'valid_from' => $this->creating() ? ['required', 'date_format:Y-m-d'] : ['prohibited'],
            'valid_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.($this->creating() ? 'valid_from' : $this->existingStart())],
            'is_active' => ['boolean'],
        ];
    }

    private function existingStart(): string
    {
        $rate = $this->route('taxRate');

        return $rate instanceof TaxRate ? $rate->valid_from->toDateString() : '1900-01-01';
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

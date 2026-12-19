<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Domain\Models\Document;
use App\Modules\Billing\Domain\Models\TaxExemption;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** RF-13 / F9: código AGT, código de imposto de Preços e vigência. */
class TaxExemptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageSettings', Document::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $current = $this->route('exemption');

        return [
            'code' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
            'tax_code' => ['required', 'string', 'max:20', Rule::exists('tax_rates', 'code'),
                Rule::unique('billing_tax_exemptions', 'tax_code')->where('valid_from', $this->input('valid_from'))->ignore($current instanceof TaxExemption ? $current->id : null)],
            'description' => ['required', 'string', 'max:255'],
            'legal_basis' => ['required', 'string', 'max:255'],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'is_active' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtoupper(trim((string) $this->input('code'))), 'is_active' => $this->boolean('is_active', true)]);
    }

    public function messages(): array
    {
        return ['tax_code.unique' => 'Já existe um motivo para este imposto com a mesma data de início.', 'tax_code.exists' => 'Código de imposto inexistente em Preços.'];
    }
}

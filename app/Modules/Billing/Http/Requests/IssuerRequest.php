<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Domain\Models\Document;
use Illuminate\Foundation\Http\FormRequest;

/** RF-01. Formato do NIF angolano `[validar regra]`: só algarismos e letras, 9 a 14 caracteres. */
class IssuerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageSettings', Document::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nif' => ['required', 'string', 'regex:/^[0-9A-Z]{9,14}$/'],
            'name' => ['required', 'string', 'max:200'],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:40'],
            'country' => ['required', 'string', 'size:2'],
            'vat_regime' => ['required', 'string', 'max:40'],
            'software_name' => ['required', 'string', 'max:100'],
            'software_version' => ['required', 'string', 'max:20'],
            'certificate_number' => ['nullable', 'string', 'max:40'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'nif' => strtoupper(preg_replace('/\s+/', '', (string) $this->input('nif')) ?? ''),
            'country' => strtoupper((string) $this->input('country', 'AO')),
        ]);
    }

    public function messages(): array
    {
        return ['nif.regex' => 'O NIF só tem algarismos e letras (9 a 14).'];
    }
}

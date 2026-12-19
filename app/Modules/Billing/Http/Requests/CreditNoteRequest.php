<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Domain\Models\Document;
use App\Modules\Shared\Domain\Money\Amount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** RF-06: motivo e valor bruto a creditar por linha (decimal, AOA). */
class CreditNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $document = $this->route('document');

        return $document instanceof Document && ($this->user()?->can('creditNote', $document) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*' => ['nullable', 'string', 'max:20'],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $v) {
            foreach ((array) $this->input('lines', []) as $id => $value) {
                if ($value !== null && $value !== '' && (Amount::parse($value) === null || (int) Amount::parse($value) < 0 || (int) Amount::parse($value) > Amount::MAX)) {
                    $v->errors()->add("lines.{$id}", 'Indique um valor válido.');
                }
            }
        }];
    }

    /** @return array<int, int> */
    public function amounts(): array
    {
        $out = [];
        foreach ((array) $this->input('lines', []) as $id => $value) {
            $minor = $value === null || $value === '' ? null : Amount::parse($value);
            if ($minor !== null && $minor > 0) {
                $out[(int) $id] = $minor;
            }
        }

        return $out;
    }

    public function messages(): array
    {
        return ['reason.required' => 'Indique o motivo.', 'reason.min' => 'O motivo deve ter pelo menos 10 caracteres.'];
    }
}

<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Domain\Models\Document;
use Illuminate\Foundation\Http\FormRequest;

class CancelDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $document = $this->route('document');

        return $document instanceof Document && ($this->user()?->can('cancel', $document) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:10', 'max:500']];
    }

    public function messages(): array
    {
        return ['reason.required' => 'Indique o motivo.', 'reason.min' => 'O motivo deve ter pelo menos 10 caracteres.'];
    }
}

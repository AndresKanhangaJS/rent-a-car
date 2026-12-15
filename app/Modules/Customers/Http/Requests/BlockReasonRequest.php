<?php

namespace App\Modules\Customers\Http\Requests;

use App\Modules\Customers\Domain\Models\CustomerBlockReason;
use App\Modules\Identity\Domain\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BlockReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CustomerBlockReasonsManage->value) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $reason = $this->route('blockReason');

        return [
            'name' => ['required', 'string', 'max:120', Rule::unique('customer_block_reasons', 'name')->ignore($reason instanceof CustomerBlockReason ? $reason->id : null)],
            'is_active' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'motivo'];
    }
}

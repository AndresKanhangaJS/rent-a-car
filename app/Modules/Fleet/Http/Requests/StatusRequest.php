<?php

namespace App\Modules\Fleet\Http\Requests;

use App\Modules\Fleet\Domain\Models\VehicleStatus;
use App\Modules\Identity\Domain\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::StatusesManage->value) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'requires_reason' => $this->boolean('requires_reason'),
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $status = $this->route('status');

        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('vehicle_statuses', 'name')->ignore($status instanceof VehicleStatus ? $status->id : null)],
            'colour' => ['required', Rule::in(['warning', 'danger', 'info', 'neutral'])],
            'requires_reason' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'nome', 'colour' => 'cor', 'requires_reason' => 'motivo obrigatório'];
    }
}

<?php

namespace App\Modules\Fleet\Http\Requests;

use App\Modules\Fleet\Domain\Models\VehicleMake;
use App\Modules\Identity\Domain\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CatalogManage->value) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'), 'is_active' => $this->boolean('is_active', true)]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $make = $this->route('make');

        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('vehicle_makes', 'name')->ignore($make instanceof VehicleMake ? $make->id : null)],
            'is_active' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'marca'];
    }
}

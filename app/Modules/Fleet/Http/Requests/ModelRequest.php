<?php

namespace App\Modules\Fleet\Http\Requests;

use App\Modules\Fleet\Domain\Models\VehicleMake;
use App\Modules\Fleet\Domain\Models\VehicleModel;
use App\Modules\Identity\Domain\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ModelRequest extends FormRequest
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
        $model = $this->route('model');
        $makeId = $make instanceof VehicleMake ? $make->id : ($model instanceof VehicleModel ? $model->make_id : 0);

        return [
            'name' => ['required', 'string', 'max:80',
                Rule::unique('vehicle_models', 'name')->where('make_id', $makeId)->ignore($model instanceof VehicleModel ? $model->id : null)],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return ['name.unique' => 'Esta marca já tem um modelo com este nome.'];
    }

    public function attributes(): array
    {
        return ['name' => 'modelo'];
    }
}

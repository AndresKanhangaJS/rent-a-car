<?php

namespace App\Modules\Fleet\Http\Requests;

use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VehicleStatusChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $vehicle = $this->route('vehicle');

        return $vehicle instanceof Vehicle && ($this->user()?->can('changeStatus', $vehicle) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status_id' => ['required', 'integer', Rule::exists('vehicle_statuses', 'id')],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return ['status_id' => 'estado', 'reason' => 'motivo'];
    }

    public function status(): VehicleStatus
    {
        return VehicleStatus::query()->findOrFail($this->integer('status_id'));
    }
}

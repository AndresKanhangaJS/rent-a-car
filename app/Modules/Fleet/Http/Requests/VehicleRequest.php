<?php

namespace App\Modules\Fleet\Http\Requests;

use App\Models\User;
use App\Modules\Fleet\Application\VehicleRules;
use App\Modules\Fleet\Domain\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;

class VehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $vehicle = $this->route('vehicle');

        return $vehicle instanceof Vehicle
            ? $this->user()?->can('update', $vehicle) ?? false
            : $this->user()?->can('create', Vehicle::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->replace(VehicleRules::normalize($this->all()));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();
        $vehicle = $this->route('vehicle');

        return VehicleRules::rules($user, $this->all(), $vehicle instanceof Vehicle ? $vehicle : null);
    }

    public function messages(): array
    {
        return VehicleRules::messages();
    }

    public function attributes(): array
    {
        return VehicleRules::attributes();
    }
}

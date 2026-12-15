<?php

namespace App\Modules\Fleet\Http\Requests;

use App\Modules\Fleet\Domain\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;

class OdometerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $vehicle = $this->route('vehicle');

        return $vehicle instanceof Vehicle && ($this->user()?->can('update', $vehicle) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['km' => ['required', 'integer', 'between:0,2000000']];
    }

    public function attributes(): array
    {
        return ['km' => 'quilometragem'];
    }
}

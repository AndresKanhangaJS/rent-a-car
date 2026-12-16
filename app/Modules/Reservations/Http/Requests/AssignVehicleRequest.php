<?php

namespace App\Modules\Reservations\Http\Requests;

use App\Modules\Reservations\Domain\Models\Reservation;
use Illuminate\Foundation\Http\FormRequest;

class AssignVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $reservation = $this->route('reservation');

        return $reservation instanceof Reservation && ($this->user()?->can('update', $reservation) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('vehicle_id') === '') {
            $this->merge(['vehicle_id' => null]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['vehicle_id' => ['present', 'nullable', 'integer']];
    }
}

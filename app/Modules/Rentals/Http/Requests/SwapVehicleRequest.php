<?php

namespace App\Modules\Rentals\Http\Requests;

use App\Models\User;
use App\Modules\Rentals\Domain\Models\RentalContract;
use Illuminate\Foundation\Http\FormRequest;

/** RF-06 / C6: troca de viatura. */
class SwapVehicleRequest extends FormRequest
{
    use RentalInput;

    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();
        $contract = $this->route('contract');

        return $contract instanceof RentalContract && ($user?->can('swap', $contract) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'vehicle_id' => ['required', 'integer'],
            'from_km' => ['required', 'integer', 'min:0', 'max:2000000'],
            'from_fuel' => ['required', 'integer', 'min:0', 'max:4'],
            'from_status_id' => ['required', 'integer'],
            'status_reason' => ['nullable', 'string', 'max:500'],
            'to_km' => ['required', 'integer', 'min:0', 'max:2000000'],
            'to_fuel' => ['required', 'integer', 'min:0', 'max:4'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return self::sharedAttributes();
    }
}

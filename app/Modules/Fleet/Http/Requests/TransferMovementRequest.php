<?php

namespace App\Modules\Fleet\Http\Requests;

use App\Modules\Fleet\Domain\Enums\FuelLevel;
use App\Modules\Fleet\Domain\Models\VehicleTransfer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Expedição (origem) ou recepção (destino): km + combustível (+ motorista na expedição). */
class TransferMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $transfer = $this->route('transfer');
        $ability = $this->route()?->getName() === 'fleet.transfers.receive' ? 'receive' : 'dispatch';

        return $transfer instanceof VehicleTransfer && ($this->user()?->can($ability, $transfer) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'km' => ['required', 'integer', 'between:0,2000000'],
            'fuel' => ['required', Rule::enum(FuelLevel::class)],
            'driver_name' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function attributes(): array
    {
        return ['km' => 'quilometragem', 'fuel' => 'combustível', 'driver_name' => 'motorista'];
    }
}

<?php

namespace App\Modules\Fleet\Http\Requests;

use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleTransfer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Pedido de transferência (sede — D5). */
class TransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', VehicleTransfer::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'vehicle_id' => ['required', 'integer', Rule::exists('vehicles', 'id')],
            'to_branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'expected_on' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return ['vehicle_id' => 'viatura', 'to_branch_id' => 'delegação de destino', 'expected_on' => 'data prevista', 'notes' => 'observações'];
    }

    /** Respeita o isolamento por delegação (404 se a viatura não for acessível). */
    public function vehicle(): Vehicle
    {
        return Vehicle::query()->findOrFail($this->integer('vehicle_id'));
    }
}

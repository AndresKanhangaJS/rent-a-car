<?php

namespace App\Modules\Fleet\Http\Resources;

use App\Modules\Fleet\Domain\Models\VehicleTransfer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin VehicleTransfer
 */
class TransferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'vehicle' => $this->whenLoaded('vehicle', fn () => [
                'id' => $this->vehicle->id,
                'plate' => $this->vehicle->plate,
                'odometer_km' => $this->vehicle->odometer_km,
                'model' => $this->vehicle->relationLoaded('model') ? $this->vehicle->model->fullName() : null,
            ]),
            'from_branch' => $this->whenLoaded('fromBranch', fn () => ['id' => $this->fromBranch->id, 'code' => $this->fromBranch->code, 'name' => $this->fromBranch->name]),
            'to_branch' => $this->whenLoaded('toBranch', fn () => ['id' => $this->toBranch->id, 'code' => $this->toBranch->code, 'name' => $this->toBranch->name]),
            'expected_on' => $this->expected_on?->toDateString(),
            'notes' => $this->notes,
            'requested_at' => $this->requested_at->toIso8601String(),
            'dispatched_at' => $this->dispatched_at?->toIso8601String(),
            'dispatch_km' => $this->dispatch_km,
            'dispatch_fuel' => $this->dispatch_fuel?->label(),
            'driver_name' => $this->driver_name,
            'received_at' => $this->received_at?->toIso8601String(),
            'receive_km' => $this->receive_km,
            'receive_fuel' => $this->receive_fuel?->label(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'can' => $user === null ? [] : [
                'dispatch' => $this->status->value === 'requested' && $user->can('dispatch', $this->resource),
                'receive' => $this->status->value === 'in_transit' && $user->can('receive', $this->resource),
                'cancel' => $this->status->value === 'requested' && $user->can('cancel', $this->resource),
            ],
        ];
    }
}

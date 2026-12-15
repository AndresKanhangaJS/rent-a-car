<?php

namespace App\Modules\Fleet\Http\Resources;

use App\Modules\Fleet\Domain\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Vehicle
 */
class VehicleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'plate' => $this->plate,
            'plate_country' => $this->plate_country,
            'vin' => $this->vin,
            'year' => $this->year,
            'colour' => $this->colour,
            'fuel_type' => $this->fuel_type->value,
            'fuel_type_label' => $this->fuel_type->label(),
            'transmission' => $this->transmission->value,
            'transmission_label' => $this->transmission->label(),
            'seats' => $this->seats,
            'odometer_km' => $this->odometer_km,
            'ownership' => $this->ownership->value,
            'ownership_label' => $this->ownership->label(),
            'lessor' => $this->lessor,
            'notes' => $this->notes,
            'retired_on' => $this->retired_on?->toDateString(),
            'branch_id' => $this->branch_id,
            'category_id' => $this->category_id,
            'model_id' => $this->model_id,
            'branch' => $this->whenLoaded('branch', fn () => ['id' => $this->branch->id, 'code' => $this->branch->code, 'name' => $this->branch->name]),
            'category' => $this->whenLoaded('category', fn () => ['id' => $this->category->id, 'code' => $this->category->code, 'name' => $this->category->name]),
            'model' => $this->whenLoaded('model', fn () => [
                'id' => $this->model->id,
                'name' => $this->model->name,
                'make' => $this->model->relationLoaded('make') ? $this->model->make->name : null,
            ]),
            'status' => $this->whenLoaded('status', fn () => VehicleStatusResource::make($this->status)),
            'created_at' => $this->created_at?->toIso8601String(),
            'can' => $user === null ? [] : [
                'update' => $user->can('update', $this->resource),
                'change_status' => $user->can('changeStatus', $this->resource),
                'transfer' => $user->can('transfer', $this->resource),
            ],
        ];
    }
}

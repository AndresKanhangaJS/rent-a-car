<?php

namespace App\Modules\Fleet\Http\Resources;

use App\Modules\Fleet\Domain\Models\VehicleStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin VehicleStatus
 */
class VehicleStatusResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'kind' => $this->kind->value,
            'colour' => $this->colour,
            'requires_reason' => $this->requires_reason,
            'is_active' => $this->is_active,
            'vehicles_count' => $this->whenCounted('vehicles'),
        ];
    }
}

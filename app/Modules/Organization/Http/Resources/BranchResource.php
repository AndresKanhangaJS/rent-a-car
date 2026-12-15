<?php

namespace App\Modules\Organization\Http\Resources;

use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Branch
 */
class BranchResource extends JsonResource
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
            'is_headquarters' => $this->is_headquarters,
            'province' => $this->province->value,
            'province_label' => $this->province->label(),
            'municipality' => $this->municipality,
            'address' => $this->address,
            'phone' => $this->phone,
            'email' => $this->email,
            'is_active' => $this->is_active,
            'users_count' => $this->whenCounted('users'),
            'can' => [
                'update' => $request->user()?->can('update', $this->resource) ?? false,
            ],
        ];
    }
}

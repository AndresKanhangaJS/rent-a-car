<?php

namespace App\Modules\Customers\Http\Resources;

use App\Modules\Customers\Application\DocumentExpiry;
use App\Modules\Customers\Domain\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Customer */
class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $individual = $this->relationLoaded('individual') ? $this->individual : null;

        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'name' => $this->name,
            'nif' => $this->nif,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'city' => $this->city,
            'province' => $this->province,
            'country' => $this->country,
            'marketing_consent' => $this->marketing_consent,
            'marketing_consent_at' => $this->marketing_consent_at?->toIso8601String(),
            'notes' => $this->notes,
            'branch' => $this->whenLoaded('branch', fn () => ['id' => $this->branch->id, 'code' => $this->branch->code, 'name' => $this->branch->name]),
            'individual' => $individual === null ? null : [
                'birth_date' => $individual->birth_date->toDateString(),
                'nationality' => $individual->nationality,
                'id_document_type' => $individual->id_document_type->value,
                'id_document_type_label' => $individual->id_document_type->label(),
                'id_document_number' => $individual->id_document_number,
                'id_document_country' => $individual->id_document_country,
                'id_document_expires_on' => $individual->id_document_expires_on?->toDateString(),
                'id_document_expiry' => DocumentExpiry::state($individual->id_document_expires_on),
            ],
            'company' => $this->whenLoaded('company', fn () => $this->company === null ? null : [
                'trade_name' => $this->company->trade_name,
                'contact_name' => $this->company->contact_name,
                'contact_phone' => $this->company->contact_phone,
                'contact_email' => $this->company->contact_email,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
            'can' => $user === null ? [] : [
                'update' => $user->can('update', $this->resource),
                'update_fiscal' => $user->can('updateFiscal', $this->resource),
                'block' => $user->can('block', $this->resource),
            ],
        ];
    }
}

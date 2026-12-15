<?php

namespace App\Modules\Pricing\Http\Requests;

use App\Modules\Pricing\Domain\Models\RatePlan;

/** RF-09: tolerância de atraso da delegação (P13). */
class PricingSettingsRequest extends PricingRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageBranch', [RatePlan::class, $this->integer('branch_id')]) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'branch_id' => $this->branchRules(),
            'grace_minutes' => ['required', 'integer', 'min:0', 'max:720'],
        ];
    }

    public function attributes(): array
    {
        return ['branch_id' => 'delegação', 'grace_minutes' => 'tolerância'];
    }
}

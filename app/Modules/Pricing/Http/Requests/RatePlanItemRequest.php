<?php

namespace App\Modules\Pricing\Http\Requests;

use App\Modules\Pricing\Application\RatePlanItemRules;
use App\Modules\Pricing\Domain\Models\RatePlan;
use App\Modules\Pricing\Domain\Models\RatePlanItem;

class RatePlanItemRequest extends PricingRequest
{
    public function authorize(): bool
    {
        $plan = $this->route('ratePlan');

        return $plan instanceof RatePlan && ($this->user()?->can('update', $plan) ?? false);
    }

    protected function prepareForValidation(): void
    {
        /** @var RatePlan $plan */
        $plan = $this->route('ratePlan');
        $this->replace(RatePlanItemRules::normalize($this->all(), $this->decimalsOf($plan->currency)));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var RatePlan $plan */
        $plan = $this->route('ratePlan');
        $item = $this->route('item');

        return RatePlanItemRules::rules($plan, $this->all(), $item instanceof RatePlanItem ? $item : null);
    }

    public function messages(): array
    {
        return RatePlanItemRules::messages();
    }

    public function attributes(): array
    {
        return RatePlanItemRules::attributes();
    }
}

<?php

namespace App\Modules\Pricing\Http\Requests;

use App\Modules\Pricing\Domain\Models\RatePlan;

class CopyRatePlanRequest extends PricingRequest
{
    public function authorize(): bool
    {
        $plan = $this->route('ratePlan');

        $user = $this->user();

        return $plan instanceof RatePlan && $user !== null && $user->can('view', $plan)
            && $user->can('manageBranch', [RatePlan::class, $this->integer('branch_id')]);
    }

    protected function prepareForValidation(): void
    {
        $this->upperIfPresent('code');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'branch_id' => $this->branchRules(),
            'code' => ['required', 'string', 'regex:'.self::CODE],
            'name' => ['required', 'string', 'max:120'],
        ];
    }

    public function messages(): array
    {
        return ['code.regex' => 'Use só letras, números e hífen (máx. 20).'];
    }

    public function attributes(): array
    {
        return ['branch_id' => 'delegação', 'code' => 'código', 'name' => 'nome'];
    }
}

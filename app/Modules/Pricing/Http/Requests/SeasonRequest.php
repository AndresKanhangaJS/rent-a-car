<?php

namespace App\Modules\Pricing\Http\Requests;

use App\Modules\Pricing\Domain\Enums\SeasonMode;
use App\Modules\Pricing\Domain\Models\Season;
use Illuminate\Validation\Rule;

class SeasonRequest extends PricingRequest
{
    public function authorize(): bool
    {
        $season = $this->route('season');

        return $season instanceof Season
            ? $this->user()?->can('update', $season) ?? false
            : $this->user()?->can('create', Season::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'adjustment_bp' => self::percent($this->input('adjustment')),
            'recurs_yearly' => $this->boolean('recurs_yearly'),
            'is_active' => $this->boolean('is_active', true),
            'priority' => self::nullable($this->input('priority')) ?? 0,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = ! $this->route('season') instanceof Season;

        return [
            'branch_id' => $creating ? $this->branchRules() : ['prohibited'],
            'name' => ['required', 'string', 'max:120'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            // Anual pode atravessar o ano (15/12 → 05/01).
            'ends_on' => ['required', 'date_format:Y-m-d', ...($this->boolean('recurs_yearly') ? [] : ['after_or_equal:starts_on'])],
            'recurs_yearly' => ['boolean'],
            'priority' => ['integer', 'min:0', 'max:1000'],
            'mode' => ['required', Rule::enum(SeasonMode::class)],
            'adjustment_bp' => ['nullable', 'required_if:mode,percent', 'integer', 'min:-10000', 'max:100000'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return ['adjustment_bp.required_if' => 'Indique a percentagem de ajuste.', 'adjustment_bp.integer' => 'Percentagem inválida (ex.: 20 ou -10,5).'];
    }

    public function attributes(): array
    {
        return ['branch_id' => 'delegação', 'name' => 'nome', 'starts_on' => 'início', 'ends_on' => 'fim', 'priority' => 'prioridade', 'mode' => 'tipo', 'adjustment_bp' => 'ajuste'];
    }
}

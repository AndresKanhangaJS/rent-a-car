<?php

namespace App\Modules\Pricing\Http\Requests;

use App\Modules\Identity\Domain\Enums\Permission;
use Carbon\CarbonImmutable;

/** RF-10: datas introduzidas na hora de Luanda. */
class QuoteRequest extends PricingRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::PricingView->value) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $extras = [];
        foreach ((array) $this->input('extras', []) as $id => $qty) {
            if ((int) $qty > 0) {
                $extras[(int) $id] = (int) $qty;
            }
        }

        $this->merge([
            'vehicle_id' => self::nullable($this->input('vehicle_id')),
            'category_id' => self::nullable($this->input('category_id')),
            'customer_id' => self::nullable($this->input('customer_id')),
            'extras' => $extras,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'branch_id' => $this->branchRules(),
            'vehicle_id' => ['nullable', 'integer', 'required_without:category_id'],
            'category_id' => ['nullable', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            // Janela do simulador (limite técnico, P24): evita cálculos absurdos; a duração é limitada no QuotePrice.
            'pickup_at' => ['required', 'date_format:Y-m-d\TH:i',
                'after_or_equal:'.now('Africa/Luanda')->subYear()->format('Y-m-d\TH:i'),
                'before_or_equal:'.now('Africa/Luanda')->addYears(2)->format('Y-m-d\TH:i')],
            'return_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:pickup_at'],
            'extras' => ['array', 'max:20'],
            'extras.*' => ['integer', 'min:1', 'max:99'],
        ];
    }

    /**
     * @return array{branch_id: int, vehicle_id: int|null, category_id: int|null, customer_id: int|null, pickup_at: CarbonImmutable, return_at: CarbonImmutable, extras: array<int, int>}
     */
    public function quoteInput(): array
    {
        $v = $this->validated();

        return [
            'branch_id' => (int) $v['branch_id'],
            'vehicle_id' => isset($v['vehicle_id']) ? (int) $v['vehicle_id'] : null,
            'category_id' => isset($v['category_id']) ? (int) $v['category_id'] : null,
            'customer_id' => isset($v['customer_id']) ? (int) $v['customer_id'] : null,
            'pickup_at' => CarbonImmutable::createFromFormat('Y-m-d\TH:i', $v['pickup_at'], 'Africa/Luanda') ?: CarbonImmutable::now(),
            'return_at' => CarbonImmutable::createFromFormat('Y-m-d\TH:i', $v['return_at'], 'Africa/Luanda') ?: CarbonImmutable::now(),
            'extras' => $v['extras'] ?? [],
        ];
    }

    public function messages(): array
    {
        return ['vehicle_id.required_without' => 'Indique a viatura ou a categoria.', 'return_at.after' => 'A devolução tem de ser posterior ao levantamento.',
            'pickup_at.after_or_equal' => 'O levantamento não pode ser há mais de um ano.', 'pickup_at.before_or_equal' => 'O levantamento não pode ser daqui a mais de dois anos.'];
    }

    public function attributes(): array
    {
        return ['branch_id' => 'delegação', 'vehicle_id' => 'viatura', 'category_id' => 'categoria', 'pickup_at' => 'levantamento', 'return_at' => 'devolução', 'extras' => 'extras'];
    }
}

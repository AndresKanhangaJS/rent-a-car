<?php

namespace App\Modules\Pricing\Http\Requests;

use App\Modules\Customers\Application\Actions\CustomerDirectory;
use App\Modules\Pricing\Domain\Enums\AgreementMode;
use App\Modules\Pricing\Domain\Models\CorporateAgreement;
use App\Modules\Shared\Domain\Money\Amount;
use Closure;
use Illuminate\Validation\Rule;

class CorporateAgreementRequest extends PricingRequest
{
    public function authorize(): bool
    {
        $agreement = $this->route('agreement');

        return $agreement instanceof CorporateAgreement
            ? $this->user()?->can('update', $agreement) ?? false
            : $this->user()?->can('create', CorporateAgreement::class) ?? false;
    }

    private function branchId(): int
    {
        $agreement = $this->route('agreement');

        return $agreement instanceof CorporateAgreement ? $agreement->branch_id : $this->integer('branch_id');
    }

    /** Moeda do acordo: escolhida na criação e depois imutável (a caução está na unidade mínima dela). */
    private function currency(): ?string
    {
        $agreement = $this->route('agreement');

        return $agreement instanceof CorporateAgreement ? $agreement->currency : self::upper($this->input('currency'));
    }

    protected function prepareForValidation(): void
    {
        $this->upperIfPresent('code');
        $this->upperIfPresent('currency');
        $this->merge([
            'valid_to' => self::nullable($this->input('valid_to')),
            'discount_bp' => self::percent($this->input('discount')),
            'rate_plan_id' => self::nullable($this->input('rate_plan_id')),
            'deposit_amount' => self::money($this->input('deposit_amount'), $this->decimalsOf($this->currency())),
            'discount_includes_extras' => $this->boolean('discount_includes_extras'),
            'km_included_per_day' => self::nullable($this->input('km_included_per_day')),
            'unlimited_km' => $this->boolean('unlimited_km'),
            'is_active' => $this->boolean('is_active', true),
            'notes' => self::nullable($this->input('notes')),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = ! $this->route('agreement') instanceof CorporateAgreement;
        $branchId = $this->branchId();

        return [
            'branch_id' => $creating ? $this->branchRules() : ['prohibited'],
            'customer_id' => $creating ? ['required', 'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($branchId) {
                    $c = app(CustomerDirectory::class)->handle([(int) $value])[(int) $value] ?? null;
                    // RN-10: empresa, activa, da mesma delegação.
                    if ($c === null || $c['branch_id'] !== $branchId || $c['type'] !== 'company' || $c['status'] !== 'active') {
                        $fail('Escolha uma empresa activa desta delegação.');
                    }
                }] : ['prohibited'],
            'code' => $creating ? ['required', 'string', 'regex:'.self::CODE] : ['prohibited'],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'currency' => $creating ? $this->activeCurrencyRules() : ['prohibited'],
            'mode' => ['required', Rule::enum(AgreementMode::class)],
            'discount_bp' => ['nullable', 'required_if:mode,discount', 'integer', 'min:1', 'max:10000'],
            'discount_includes_extras' => ['boolean'],
            'rate_plan_id' => ['nullable', 'required_if:mode,rate_plan', 'integer',
                Rule::exists('rate_plans', 'id')->where('branch_id', $branchId)->where('currency', $this->currency())],
            'deposit_amount' => ['nullable', 'integer', 'min:0', 'max:'.Amount::MAX],
            'km_included_per_day' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'unlimited_km' => ['boolean'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'Use só letras, números e hífen (máx. 20).',
            'discount_bp.required_if' => 'Indique a percentagem de desconto.',
            'discount_bp.integer' => 'Percentagem inválida (ex.: 10 ou 7,5).',
            'rate_plan_id.required_if' => 'Escolha o tarifário do acordo.',
            'rate_plan_id.exists' => 'O tarifário tem de ser desta delegação e da moeda do acordo.',
            'deposit_amount.integer' => 'Valor inválido.',
        ];
    }

    public function attributes(): array
    {
        return ['branch_id' => 'delegação', 'customer_id' => 'empresa', 'code' => 'código', 'valid_from' => 'início', 'valid_to' => 'fim', 'mode' => 'tipo', 'currency' => 'moeda', 'discount_bp' => 'desconto', 'rate_plan_id' => 'tarifário', 'deposit_amount' => 'caução', 'km_included_per_day' => 'km por dia'];
    }
}

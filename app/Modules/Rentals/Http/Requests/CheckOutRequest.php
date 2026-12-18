<?php

namespace App\Modules\Rentals\Http\Requests;

use App\Models\User;
use App\Modules\Rentals\Application\RentalRules;
use App\Modules\Rentals\Domain\Enums\DepositMethod;
use App\Modules\Rentals\Domain\Models\RentalContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** RF-03 / §10: entrega da viatura. */
class CheckOutRequest extends FormRequest
{
    use RentalInput;

    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();
        $contract = $this->route('contract');

        return $contract instanceof RentalContract && ($user?->can('checkOut', $contract) ?? false);
    }

    protected function prepareForValidation(): void
    {
        foreach (['deposit_method', 'deposit_reference', 'upgrade_reason', 'expected_return_at'] as $key) {
            if ($this->input($key) === '') {
                $this->merge([$key => null]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'vehicle_id' => ['required', 'integer'],
            'driver_id' => ['required', 'integer'],
            'additional_drivers' => ['array', 'max:'.RentalRules::MAX_ADDITIONAL_DRIVERS],
            'additional_drivers.*' => ['integer', 'distinct'],
            'out_km' => ['required', 'integer', 'min:0', 'max:2000000'],
            'out_fuel' => ['required', 'integer', 'min:0', 'max:4'],
            'deposit_method' => ['nullable', Rule::enum(DepositMethod::class)],
            // Pagamentos RN-09: a referência do comprovativo é obrigatória excepto em numerário.
            'deposit_reference' => ['nullable', 'string', 'max:100', Rule::requiredIf(fn () => ! in_array($this->input('deposit_method'), [null, DepositMethod::Cash->value], true))],
            'upgrade_reason' => ['nullable', 'string', 'max:500'],
            'expected_return_at' => ['nullable', 'date_format:'.self::LOCAL],
            ...self::damageRules(),
            ...self::checklistRules(false),
        ];
    }

    /** @return array<string, mixed> */
    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated();
        $contract = $this->route('contract');
        // A devolução prevista só se corrige aqui num walk-in.
        if (isset($data['expected_return_at']) && $contract instanceof RentalContract && $contract->reservation_id === null) {
            $data['expected_return_at'] = self::localToUtc($data['expected_return_at']);
        } else {
            unset($data['expected_return_at']);
        }

        return $key === null ? $data : data_get($data, $key, $default);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return self::sharedAttributes();
    }
}

<?php

namespace App\Modules\Rentals\Http\Requests;

use App\Models\User;
use App\Modules\Fleet\Application\Actions\RentalFleet;
use App\Modules\Rentals\Domain\Models\RentalContract;
use App\Modules\Shared\Domain\Money\Amount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** RF-13: configuração da delegação. */
class RentalSettingsRequest extends FormRequest
{
    use RentalInput;

    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('manageSettings', [RentalContract::class, $this->integer('branch_id')]);
    }

    protected function prepareForValidation(): void
    {
        $currency = is_string($this->input('fuel_currency')) ? mb_strtoupper($this->input('fuel_currency')) : 'AOA';
        $rates = [];
        foreach ((array) $this->input('fuel_rates', []) as $categoryId => $value) {
            $rates[$categoryId] = self::money($value, $currency);
        }
        $this->merge([
            'fuel_currency' => $currency, 'fuel_rates' => $rates,
            'default_return_status_id' => $this->input('default_return_status_id') === '' ? null : $this->input('default_return_status_id'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $statuses = array_column(app(RentalFleet::class)->returnStatuses(), 'value');

        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')],
            'default_return_status_id' => ['nullable', Rule::in($statuses)],
            'fuel_currency' => ['required', Rule::exists('currencies', 'code')->where('is_active', true)],
            'fuel_rates' => ['array', 'max:200'],
            'fuel_rates.*' => ['nullable', 'integer', 'min:0', 'max:'.Amount::MAX],
        ];
    }

    /** @return array{branch_id: int, default_return_status_id: int|null, fuel_currency: string, fuel_rates: array<int, int|null>} */
    public function settings(): array
    {
        $data = $this->validated();
        $rates = [];
        foreach ($data['fuel_rates'] ?? [] as $categoryId => $amount) {
            $rates[(int) $categoryId] = $amount === null ? null : (int) $amount;
        }

        return [
            'branch_id' => (int) $data['branch_id'],
            'default_return_status_id' => $data['default_return_status_id'] === null ? null : (int) $data['default_return_status_id'],
            'fuel_currency' => (string) $data['fuel_currency'], 'fuel_rates' => $rates,
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['default_return_status_id' => 'estado depois da devolução', 'fuel_currency' => 'moeda', 'fuel_rates.*' => 'valor por ¼'];
    }
}

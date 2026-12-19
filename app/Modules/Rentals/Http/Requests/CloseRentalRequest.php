<?php

namespace App\Modules\Rentals\Http\Requests;

use App\Models\User;
use App\Modules\Rentals\Domain\Enums\AdjustmentKind;
use App\Modules\Rentals\Domain\Models\RentalContract;
use App\Modules\Shared\Domain\Money\Amount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** RF-09 / C3 / C9: avaliação de danos, ajustes e fecho. Valores na moeda do contrato. */
class CloseRentalRequest extends FormRequest
{
    use RentalInput;

    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();
        $contract = $this->route('contract');

        return $contract instanceof RentalContract && ($user?->can('close', $contract) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $contract = $this->route('contract');
        $currency = $contract instanceof RentalContract ? (string) $contract->currency : 'AOA';

        $damages = [];
        foreach ((array) $this->input('damages', []) as $id => $value) {
            if ($value !== null && $value !== '') {
                $damages[$id] = self::money($value, $currency);
            }
        }
        $checklist = [];
        foreach ((array) $this->input('checklist', []) as $id => $value) {
            if ($value !== null && $value !== '') {
                $checklist[$id] = self::money($value, $currency);
            }
        }
        $adjustments = array_map(fn ($a) => [...(array) $a, 'amount' => self::money(((array) $a)['amount'] ?? null, $currency)], array_values((array) $this->input('adjustments', [])));

        $this->merge(['damages' => $damages, 'checklist' => $checklist, 'adjustments' => $adjustments, 'close' => $this->boolean('close')]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'damages' => ['array', 'max:30'],
            'damages.*' => ['integer', 'min:0', 'max:'.Amount::MAX],
            'checklist' => ['array', 'max:50'],
            'checklist.*' => ['integer', 'min:0', 'max:'.Amount::MAX],
            'adjustments' => ['array', 'max:10'],
            'adjustments.*.kind' => ['required', Rule::enum(AdjustmentKind::class)],
            'adjustments.*.amount' => ['required', 'integer', 'min:1', 'max:'.Amount::MAX],
            'adjustments.*.reason' => ['required', 'string', 'max:500'],
            'close' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['damages.*' => 'valor do dano', 'checklist.*' => 'valor do item', 'adjustments.*.kind' => 'tipo de ajuste', 'adjustments.*.amount' => 'valor', 'adjustments.*.reason' => 'motivo'];
    }
}

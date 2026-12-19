<?php

namespace App\Modules\Rentals\Http\Requests;

use App\Models\User;
use App\Modules\Rentals\Domain\Models\RentalContract;
use App\Modules\Shared\Domain\Money\Amount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** C11 / C13: condições gerais e lista de verificação (sede). */
class RentalCatalogRequest extends FormRequest
{
    use RentalInput;

    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user?->can('manageCatalog', RentalContract::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'terms_text' => $this->input('terms_text') === '' ? null : $this->input('terms_text'),
            'items' => array_values(array_map(fn ($i) => [
                'id' => ($i['id'] ?? null) === '' ? null : ($i['id'] ?? null),
                'name' => is_string($i['name'] ?? null) ? trim($i['name']) : ($i['name'] ?? null),
                'is_active' => filter_var($i['is_active'] ?? true, FILTER_VALIDATE_BOOL),
                'currency' => is_string($i['currency'] ?? null) && $i['currency'] !== '' ? mb_strtoupper($i['currency']) : 'AOA',
                'reference_amount' => self::money($i['reference_amount'] ?? null, is_string($i['currency'] ?? null) && $i['currency'] !== '' ? mb_strtoupper($i['currency']) : 'AOA'),
            ], array_filter((array) $this->input('items', []), 'is_array'))),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'terms_text' => ['nullable', 'string', 'max:20000'],
            'items' => ['array', 'max:50'],
            'items.*.id' => ['nullable', 'integer', Rule::exists('rental_checklist_items', 'id')],
            'items.*.name' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'items.*.is_active' => ['boolean'],
            'items.*.reference_amount' => ['nullable', 'integer', 'min:0', 'max:'.Amount::MAX],
            'items.*.currency' => ['required', Rule::exists('currencies', 'code')->where('is_active', true)],
        ];
    }

    /** @return array{terms_text: string|null, items: list<array{id: int|null, name: string, is_active: bool, reference_amount: int|null, currency: string|null}>} */
    public function catalog(): array
    {
        $data = $this->validated();

        return [
            'terms_text' => $data['terms_text'] ?? null,
            'items' => array_values(array_map(fn (array $i) => [
                'id' => isset($i['id']) ? (int) $i['id'] : null, 'name' => (string) $i['name'], 'is_active' => (bool) $i['is_active'],
                'reference_amount' => isset($i['reference_amount']) ? (int) $i['reference_amount'] : null,
                'currency' => isset($i['reference_amount']) ? (string) $i['currency'] : null,
            ], $data['items'] ?? [])),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['terms_text' => 'condições gerais', 'items.*.name' => 'nome do item', 'items.*.reference_amount' => 'valor de referência', 'items.*.currency' => 'moeda'];
    }
}

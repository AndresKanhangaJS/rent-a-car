<?php

namespace App\Modules\Reservations\Http\Requests;

use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Reservations\Domain\Models\Reservation;
use Illuminate\Foundation\Http\FormRequest;

/** RF-14: limites por papel, em % (→ pontos base). */
class DiscountLimitsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageDiscountLimits', Reservation::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $limits = [];
        foreach ((array) $this->input('limits', []) as $role => $value) {
            $v = str_replace([' ', ','], ['', '.'], trim((string) $value));
            $limits[$role] = preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/', $v, $m) === 1
                ? (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0')
                : $value;
        }
        $this->merge(['limits' => $limits]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'limits' => ['required', 'array'],
            'limits.*' => ['integer', 'min:0', 'max:10000'],
        ];
    }

    /** @return list<\Closure> */
    public function after(): array
    {
        $roles = array_map(fn (Role $r) => $r->value, Role::cases());

        return [function ($validator) use ($roles) {
            foreach (array_keys((array) $this->input('limits', [])) as $role) {
                if (! in_array($role, $roles, true)) {
                    $validator->errors()->add('limits', 'Papel inválido.');
                }
            }
        }];
    }

    public function messages(): array
    {
        return ['limits.*.integer' => 'Percentagem inválida.', 'limits.*.max' => 'O máximo é 100%.'];
    }

    /** @return array<string, int> */
    public function limits(): array
    {
        /** @var array<string, int> */
        return $this->validated()['limits'];
    }
}

<?php

namespace App\Modules\Reservations\Http\Requests;

use App\Models\User;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Reservations\Domain\Models\Reservation;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Criação, alteração e pré-visualização (§10). Datas na hora de Luanda (`datetime-local`).
 * Regras que dependem da delegação, do cliente e da frota ficam nas Actions (RN-01 a RN-09).
 */
class ReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();
        $reservation = $this->route('reservation');

        if ($reservation instanceof Reservation) {
            return $user?->can('update', $reservation) ?? false;
        }

        // Criação e pré-visualização (RF-02); a delegação é verificada no controller.
        return $user?->can('create', Reservation::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $percent = $this->input('manual_discount');
        $this->merge([
            'manual_discount_bp' => self::percent($percent),
            'requires_prepayment' => $this->boolean('requires_prepayment'),
            'extras' => is_array($this->input('extras')) ? array_filter($this->input('extras'), fn ($q) => $q !== null && $q !== '' && $q !== 0 && $q !== '0') : [],
        ]);
        foreach (['driver_id', 'model_id', 'vehicle_id', 'notes', 'discount_reason'] as $key) {
            if ($this->input($key) === '') {
                $this->merge([$key => null]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = ! $this->route('reservation') instanceof Reservation;
        /** @var User $user */
        $user = $this->user();

        return [
            'branch_id' => $creating ? ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true),
                function (string $attribute, mixed $value, Closure $fail) use ($user) {
                    if (! app(BranchAccess::class)->canAccess($user, (int) $value)) {
                        $fail('Não tem acesso a esta delegação.');
                    }
                }] : ['prohibited'],
            'customer_id' => $creating ? ['required', 'integer'] : ['prohibited'],
            'driver_id' => ['nullable', 'integer'],
            'return_branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'category_id' => ['required', 'integer', Rule::exists('vehicle_categories', 'id')->where('is_active', true)],
            'model_id' => ['nullable', 'integer', Rule::exists('vehicle_models', 'id')->where('is_active', true)],
            'vehicle_id' => ['nullable', 'integer'],
            'pickup_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'return_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:pickup_at'],
            'extras' => ['array', 'max:30'],
            'extras.*' => ['integer', 'min:0', 'max:99'],
            'manual_discount_bp' => ['integer', 'min:0', 'max:10000'],
            'discount_reason' => ['nullable', 'required_unless:manual_discount_bp,0', 'string', 'min:3', 'max:500'],
            'requires_prepayment' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'confirm' => ['sometimes', 'boolean'],
            'reservation_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }

    /** @return list<Closure> */
    public function after(): array
    {
        return [function ($validator) {
            foreach (array_keys((array) $this->input('extras', [])) as $key) {
                if (! ctype_digit((string) $key)) {
                    $validator->errors()->add('extras', 'Extra inválido.');

                    return;
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'manual_discount_bp.integer' => 'Desconto inválido (use por exemplo 5 ou 7,5).',
            'manual_discount_bp.max' => 'Desconto inválido.',
            'discount_reason.required_unless' => 'Indique a justificação do desconto.',
            'return_at.after' => 'A devolução tem de ser posterior ao levantamento.',
            'pickup_at.date_format' => 'Data e hora inválidas.',
            'return_at.date_format' => 'Data e hora inválidas.',
        ];
    }

    public function attributes(): array
    {
        return [
            'branch_id' => 'delegação', 'customer_id' => 'cliente', 'driver_id' => 'condutor', 'return_branch_id' => 'delegação de devolução',
            'category_id' => 'categoria', 'model_id' => 'modelo', 'vehicle_id' => 'viatura', 'pickup_at' => 'levantamento',
            'return_at' => 'devolução', 'manual_discount_bp' => 'desconto', 'discount_reason' => 'justificação', 'notes' => 'notas',
        ];
    }

    /** «5», «7,5» (%) → pontos base; vazio → 0; inválido mantém-se para falhar. */
    private static function percent(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return 0;
        }
        if (! is_string($value) && ! is_int($value)) {
            return $value;
        }
        $v = str_replace([' ', ','], ['', '.'], trim((string) $value));
        if (preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/', $v, $m) !== 1) {
            return $value;
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }
}

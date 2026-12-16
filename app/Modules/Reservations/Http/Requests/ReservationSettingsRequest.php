<?php

namespace App\Modules\Reservations\Http\Requests;

use App\Models\User;
use App\Modules\Reservations\Domain\Models\Reservation;
use App\Modules\Shared\Domain\Money\Amount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** RF-13 / §10: configuração por delegação; penalizações em % (→ pontos base) ou valor (→ unidade mínima). */
class ReservationSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('manageSettings', [Reservation::class, $this->integer('branch_id')]);
    }

    protected function prepareForValidation(): void
    {
        $currency = is_string($this->input('fee_currency')) ? mb_strtoupper($this->input('fee_currency')) : 'AOA';
        $decimals = (int) (DB::table('currencies')->where('code', $currency)->value('decimals') ?? 2);
        $merge = ['fee_currency' => $currency, 'requires_prepayment_default' => $this->boolean('requires_prepayment_default')];

        foreach (['cancellation', 'no_show'] as $kind) {
            $merge["{$kind}_fee_bp"] = self::percent($this->input("{$kind}_fee_percent"));
            $amount = $this->input("{$kind}_fee_value");
            $merge["{$kind}_fee_amount"] = $amount === null || $amount === '' ? null : (Amount::parse($amount, $decimals) ?? $amount);
        }
        if ($this->input('one_way_extra_id') === '') {
            $merge['one_way_extra_id'] = null;
        }

        $this->merge($merge);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $branchId = $this->integer('branch_id');

        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')],
            'buffer_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'pending_hold_minutes' => ['required', 'integer', 'min:15', 'max:10080'],
            'min_advance_minutes' => ['required', 'integer', 'min:0', 'max:43200'],
            'max_advance_days' => ['required', 'integer', 'min:1', 'max:730'],
            'no_show_after_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'free_cancellation_hours' => ['required', 'integer', 'min:0', 'max:720'],
            'cancellation_fee_type' => ['required', Rule::in(['none', 'percent', 'fixed'])],
            'cancellation_fee_bp' => ['nullable', 'required_if:cancellation_fee_type,percent', 'integer', 'min:1', 'max:10000'],
            'cancellation_fee_amount' => ['nullable', 'required_if:cancellation_fee_type,fixed', 'integer', 'min:1', 'max:'.Amount::MAX],
            'no_show_fee_type' => ['required', Rule::in(['none', 'percent', 'fixed'])],
            'no_show_fee_bp' => ['nullable', 'required_if:no_show_fee_type,percent', 'integer', 'min:1', 'max:10000'],
            'no_show_fee_amount' => ['nullable', 'required_if:no_show_fee_type,fixed', 'integer', 'min:1', 'max:'.Amount::MAX],
            'fee_currency' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')->where('is_active', true)],
            'requires_prepayment_default' => ['boolean'],
            'one_way_extra_id' => ['nullable', 'integer', Rule::exists('extras', 'id')->where('branch_id', $branchId)],
        ];
    }

    public function messages(): array
    {
        return [
            'cancellation_fee_bp.required_if' => 'Indique a percentagem.', 'no_show_fee_bp.required_if' => 'Indique a percentagem.',
            'cancellation_fee_amount.required_if' => 'Indique o valor.', 'no_show_fee_amount.required_if' => 'Indique o valor.',
            'cancellation_fee_bp.integer' => 'Percentagem inválida.', 'no_show_fee_bp.integer' => 'Percentagem inválida.',
            'cancellation_fee_amount.integer' => 'Valor inválido.', 'no_show_fee_amount.integer' => 'Valor inválido.',
        ];
    }

    private static function percent(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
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

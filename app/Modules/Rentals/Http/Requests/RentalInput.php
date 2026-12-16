<?php

namespace App\Modules\Rentals\Http\Requests;

use App\Modules\Pricing\Application\Actions\BranchExtras;
use App\Modules\Rentals\Domain\Enums\DamageSeverity;
use App\Modules\Rentals\Domain\Enums\DamageType;
use App\Modules\Rentals\Domain\Enums\DamageZone;
use App\Modules\Rentals\Domain\Models\RentalChecklistItem;
use App\Modules\Shared\Domain\Money\Amount;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/** Regras partilhadas dos formulários de Contratos (§10): datas de Luanda, valores, danos e lista de verificação. */
trait RentalInput
{
    protected const string LOCAL = 'Y-m-d\TH:i';

    /** Data/hora local (Luanda) do formulário em UTC; null se vazia ou inválida (a regra date_format dá o erro). */
    protected static function localToUtc(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        $date = CarbonImmutable::createFromFormat(self::LOCAL, $value, 'Africa/Luanda');

        return $date === null ? null : $date->utc();
    }

    /** Valor monetário em unidades mínimas; devolve o texto original se for inválido (a regra integer dá o erro). */
    protected static function money(mixed $value, string $currency): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        $decimals = app(BranchExtras::class)->decimals()[$currency] ?? 2;

        return Amount::parse($value, $decimals) ?? $value;
    }

    /** @return array<string, mixed> */
    protected static function damageRules(): array
    {
        return [
            'damages' => ['array', 'max:30'],
            'damages.*.zone' => ['required', Rule::enum(DamageZone::class)],
            'damages.*.type' => ['required', Rule::enum(DamageType::class)],
            'damages.*.severity' => ['required', Rule::enum(DamageSeverity::class)],
            'damages.*.description' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, mixed> */
    protected static function checklistRules(bool $withAmount): array
    {
        $ids = RentalChecklistItem::query()->where('is_active', true)->pluck('id')->map(fn ($id) => (string) $id)->all();

        return [
            'checklist' => ['array', 'max:50', function (string $attribute, mixed $value, \Closure $fail) use ($ids) {
                foreach (array_keys((array) $value) as $key) {
                    if (! in_array((string) $key, $ids, true)) {
                        $fail('Item da lista de verificação inválido.');
                    }
                }
            }],
            'checklist.*.present' => ['required', 'boolean'],
            'checklist.*.note' => ['nullable', 'string', 'max:200'],
            ...($withAmount ? ['checklist.*.amount' => ['nullable', 'integer', 'min:0', 'max:'.Amount::MAX]] : []),
        ];
    }

    /** @return array<string, string> */
    protected static function sharedAttributes(): array
    {
        return [
            'vehicle_id' => 'viatura', 'driver_id' => 'condutor', 'additional_drivers' => 'condutores adicionais',
            'out_km' => 'km de saída', 'in_km' => 'km de chegada', 'out_fuel' => 'combustível de saída', 'in_fuel' => 'combustível de chegada',
            'expected_return_at' => 'devolução prevista', 'returned_at' => 'hora da devolução', 'deposit_method' => 'forma da caução',
            'deposit_reference' => 'referência da caução', 'upgrade_reason' => 'motivo', 'reason' => 'motivo',
            'damages.*.zone' => 'zona', 'damages.*.type' => 'tipo de dano', 'damages.*.severity' => 'gravidade',
            'damages.*.description' => 'descrição', 'actual_return_branch_id' => 'delegação de devolução', 'vehicle_status_id' => 'estado da viatura',
            'status_reason' => 'motivo do estado', 'from_km' => 'km da viatura anterior', 'to_km' => 'km da nova viatura',
            'from_fuel' => 'combustível da viatura anterior', 'to_fuel' => 'combustível da nova viatura', 'from_status_id' => 'estado da viatura anterior',
        ];
    }
}

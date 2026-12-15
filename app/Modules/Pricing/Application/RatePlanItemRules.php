<?php

namespace App\Modules\Pricing\Application;

use App\Modules\Fleet\Application\Actions\PricingTargets;
use App\Modules\Pricing\Domain\Enums\RateUnit;
use App\Modules\Pricing\Domain\Enums\SeasonMode;
use App\Modules\Pricing\Domain\Enums\TargetType;
use App\Modules\Pricing\Domain\Models\RatePlan;
use App\Modules\Pricing\Domain\Models\RatePlanItem;
use App\Modules\Pricing\Domain\Models\Season;
use App\Modules\Shared\Domain\Money\Amount;
use Closure;
use Illuminate\Validation\Rule;

/** Validação de um item de preço e dos seus escalões (§10, RN-03, RN-04). Partilhada pelo formulário e pela importação. */
final class RatePlanItemRules
{
    public const int MAX_BANDS = 20;

    public const int MAX_HOURS = 876_000;

    /**
     * Converte valores monetários («12 500,00») em unidades mínimas; inválidos ficam como texto para falhar a validação.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input, int $decimals = 2): array
    {
        foreach (['extra_km_amount', 'deposit_amount'] as $key) {
            $input[$key] = ($input[$key] ?? '') === '' ? 0 : (Amount::parse($input[$key], $decimals) ?? $input[$key]);
        }
        foreach (['km_included_per_day', 'season_id'] as $key) {
            if (($input[$key] ?? null) === '') {
                $input[$key] = null;
            }
        }

        $bands = is_array($input['bands'] ?? null) ? array_values($input['bands']) : [];
        foreach ($bands as $i => $band) {
            if (! is_array($band)) {
                continue;
            }
            $bands[$i]['amount'] = Amount::parse($band['amount'] ?? null, $decimals) ?? ($band['amount'] ?? null);
            $bands[$i]['to_hours'] = ($band['to_hours'] ?? '') === '' ? null : $band['to_hours'];
        }
        $input['bands'] = $bands;

        return $input;
    }

    /**
     * @param  array<string, mixed>  $input  normalizado
     * @return array<string, mixed>
     */
    public static function rules(RatePlan $plan, array $input, ?RatePlanItem $item = null): array
    {
        $type = TargetType::tryFrom((string) ($input['target_type'] ?? ''));

        return [
            'target_type' => ['required', Rule::enum(TargetType::class)],
            'target_id' => ['required', 'integer', 'min:1',
                function (string $attribute, mixed $value, Closure $fail) use ($type, $plan) {
                    if ($type !== null && app(PricingTargets::class)->handle($type->value, [(int) $value], $plan->branch_id) === []) {
                        $fail($type === TargetType::Vehicle ? 'A viatura não existe nesta delegação.' : "{$type->label()} inexistente.");
                    }
                },
                Rule::unique('rate_plan_items', 'target_id')->where('rate_plan_id', $plan->id)
                    ->where('target_type', $type->value ?? '')->where('season_key', (int) ($input['season_id'] ?? 0))
                    ->ignore($item?->id),
            ],
            'season_id' => ['nullable', 'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($plan) {
                    $season = Season::query()->withoutGlobalScopes()->where('branch_id', $plan->branch_id)->find((int) $value);
                    if ($season === null) {
                        $fail('A época não existe nesta delegação.');
                    } elseif ($season->mode !== SeasonMode::OwnPrices) {
                        $fail('Só épocas com preços próprios aceitam preços específicos.');
                    }
                }],
            'km_included_per_day' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'extra_km_amount' => ['required', 'integer', 'min:0', 'max:'.Amount::MAX],
            'deposit_amount' => ['required', 'integer', 'min:0', 'max:'.Amount::MAX],
            'bands' => ['required', 'array', 'min:1', 'max:'.self::MAX_BANDS, self::continuity(...)],
            'bands.*.unit' => ['required', Rule::enum(RateUnit::class)],
            'bands.*.from_hours' => ['required', 'integer', 'min:0', 'max:876000'],
            'bands.*.to_hours' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_HOURS],
            'bands.*.amount' => ['required', 'integer', 'min:0', 'max:'.Amount::MAX],
        ];
    }

    /** RN-04: escalões começam em 0, são contíguos e só o último pode ser aberto. */
    public static function continuity(string $attribute, mixed $bands, Closure $fail): void
    {
        if (! is_array($bands)) {
            return;
        }

        $bands = array_values(array_filter($bands, 'is_array'));
        usort($bands, fn (array $a, array $b) => (int) ($a['from_hours'] ?? 0) <=> (int) ($b['from_hours'] ?? 0));
        $expected = 0;
        $last = count($bands) - 1;

        foreach ($bands as $i => $band) {
            $from = (int) ($band['from_hours'] ?? -1);
            $to = $band['to_hours'] ?? null;
            if ($from !== $expected) {
                $fail($i === 0 ? 'O primeiro escalão tem de começar em 0 horas.' : "Os escalões têm de ser contíguos (esperado início em {$expected} h).");

                return;
            }
            if ($to === null && $i !== $last) {
                $fail('Só o último escalão pode não ter fim.');

                return;
            }
            if ($to !== null && (int) $to <= $from) {
                $fail("O escalão que começa em {$from} h tem de terminar depois do início.");

                return;
            }
            $expected = $to === null ? $expected : (int) $to;
        }
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return [
            'target_type' => 'tipo de alvo', 'target_id' => 'alvo', 'season_id' => 'época',
            'km_included_per_day' => 'km incluídos por dia', 'extra_km_amount' => 'preço por km extra',
            'deposit_amount' => 'caução', 'bands' => 'escalões', 'bands.*.unit' => 'unidade',
            'bands.*.from_hours' => 'início (h)', 'bands.*.to_hours' => 'fim (h)', 'bands.*.amount' => 'valor',
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'target_id.unique' => 'Este tarifário já tem um preço para este alvo nesta época.',
            'extra_km_amount.integer' => 'Valor inválido.',
            'deposit_amount.integer' => 'Valor inválido.',
            'bands.*.amount.integer' => 'Valor inválido.',
        ];
    }
}

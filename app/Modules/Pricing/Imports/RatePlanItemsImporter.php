<?php

namespace App\Modules\Pricing\Imports;

use App\Models\User;
use App\Modules\Fleet\Application\Actions\PricingTargets;
use App\Modules\Pricing\Application\Actions\SaveRatePlanItem;
use App\Modules\Pricing\Application\RatePlanItemRules;
use App\Modules\Pricing\Application\SinglePriceGuard;
use App\Modules\Pricing\Domain\Enums\RateUnit;
use App\Modules\Pricing\Domain\Enums\SeasonMode;
use App\Modules\Pricing\Domain\Enums\TargetType;
use App\Modules\Pricing\Domain\Models\Currency;
use App\Modules\Pricing\Domain\Models\RatePlan;
use App\Modules\Pricing\Domain\Models\RatePlanItem;
use App\Modules\Pricing\Domain\Models\Season;
use App\Modules\Shared\Domain\Money\Amount;
use App\Modules\Shared\Import\Importer;
use BackedEnum;
use Illuminate\Support\Str;

/**
 * RF-11 / RN-14: preços de tarifários, **uma linha por escalão**. As linhas do mesmo tarifário + alvo + época
 * formam um item; têm de vir seguidas, por ordem de início, a começar em 0 h (RN-04). Um item existente é substituído.
 */
class RatePlanItemsImporter implements Importer
{
    /** @var array<string, RatePlan|null> */
    private array $plans = [];

    /** @var array<int, array{category: array<string, int>, model: array<string, int>, vehicle: array<string, int>}> */
    private array $lookups = [];

    /** @var array<int, array<string, Season>> */
    private array $seasons = [];

    /** @var array<string, array{expected: int, open: bool, count: int}> */
    private array $groups = [];

    public function __construct(private readonly PricingTargets $targets, private readonly SaveRatePlanItem $save) {}

    public function type(): string
    {
        return 'pricing.rate-plan-items';
    }

    public function label(): string
    {
        return 'Preços de tarifários';
    }

    public function authorize(User $user): bool
    {
        return $user->can('pricing.import') && $user->can('create', RatePlan::class);
    }

    public function columns(): array
    {
        return [
            'branch' => ['header' => 'Delegação (código)', 'example' => 'LDA-SEDE', 'required' => true],
            'rate_plan' => ['header' => 'Tarifário (código)', 'example' => 'BASE-2027', 'required' => true],
            'target_type' => ['header' => 'Tipo de alvo', 'example' => 'Categoria', 'required' => true],
            'target' => ['header' => 'Alvo (código / Marca Modelo / matrícula)', 'example' => 'SUV', 'required' => true],
            'season' => ['header' => 'Época', 'example' => '', 'required' => false],
            'km_included_per_day' => ['header' => 'Km incluídos/dia (vazio = ilimitada)', 'example' => '200', 'required' => false],
            'extra_km_amount' => ['header' => 'Preço km extra', 'example' => '150,00', 'required' => false],
            'deposit_amount' => ['header' => 'Caução', 'example' => '150000,00', 'required' => false],
            'unit' => ['header' => 'Unidade', 'example' => 'Dia', 'required' => true],
            'from_hours' => ['header' => 'Desde (h)', 'example' => '0', 'required' => true],
            'to_hours' => ['header' => 'Até (h, exclusivo)', 'example' => '72', 'required' => false],
            'amount' => ['header' => 'Valor', 'example' => '25000,00', 'required' => true],
        ];
    }

    public function validate(array $row, User $user): array
    {
        $errors = [];
        $branch = mb_strtoupper(trim($row['branch'] ?? ''));
        $code = mb_strtoupper(trim($row['rate_plan'] ?? ''));
        $plan = $this->plans["{$branch}|{$code}"] ??= RatePlan::query()->where('code', $code)
            ->whereHas('branch', fn ($q) => $q->where('code', $branch))->first();

        if ($plan === null || ! $user->can('update', $plan)) {
            return [null, ['rate_plan' => 'Tarifário inexistente nesta delegação ou sem permissão.']];
        }

        $decimals = (int) (Currency::query()->whereKey($plan->currency)->value('decimals') ?? 2);
        $type = self::enumValue(TargetType::class, $row['target_type'] ?? '');
        $lookup = $this->lookups[$plan->branch_id] ??= $this->targets->lookup($plan->branch_id);
        $key = trim($row['target'] ?? '');
        $targetId = match ($type) {
            'category', 'model' => $lookup[$type][mb_strtoupper(preg_replace('/\s+/', ' ', $key) ?? $key)] ?? null,
            'vehicle' => $lookup['vehicle'][PricingTargets::normalizePlate($key)] ?? null,
            default => null,
        };
        if ($type === null) {
            $errors['target_type'] = 'Use Categoria, Modelo ou Viatura.';
        } elseif ($targetId === null) {
            $errors['target'] = 'Alvo inexistente (viaturas: só da delegação do tarifário).';
        }

        $seasonId = null;
        $seasonName = trim($row['season'] ?? '');
        if ($seasonName !== '') {
            $this->seasons[$plan->branch_id] ??= Season::query()->withoutGlobalScopes()->where('branch_id', $plan->branch_id)->get()
                ->keyBy(fn (Season $s) => mb_strtoupper($s->name))->all();
            $season = $this->seasons[$plan->branch_id][mb_strtoupper($seasonName)] ?? null;
            if ($season === null || $season->mode !== SeasonMode::OwnPrices) {
                $errors['season'] = 'Época inexistente ou sem preços próprios.';
            }
            $seasonId = $season?->id;
        }

        $unit = self::enumValue(RateUnit::class, $row['unit'] ?? '');
        $from = filter_var(trim($row['from_hours'] ?? ''), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => RatePlanItemRules::MAX_HOURS - 1]]);
        $toRaw = trim($row['to_hours'] ?? '');
        $to = $toRaw === '' ? null : filter_var($toRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => RatePlanItemRules::MAX_HOURS]]);
        $amount = Amount::parse($row['amount'] ?? '', $decimals);
        $km = trim($row['km_included_per_day'] ?? '');
        $kmValue = $km === '' ? null : filter_var($km, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
        $extraKm = trim($row['extra_km_amount'] ?? '') === '' ? 0 : Amount::parse($row['extra_km_amount'], $decimals);
        $deposit = trim($row['deposit_amount'] ?? '') === '' ? 0 : Amount::parse($row['deposit_amount'], $decimals);

        if ($unit === null) {
            $errors['unit'] = 'Use Hora, Dia, Semana ou Mês.';
        }
        if ($from === false) {
            $errors['from_hours'] = 'Número de horas inválido.';
        }
        if ($to === false || ($to !== null && $from !== false && $to <= $from)) {
            $errors['to_hours'] = 'Tem de ser maior do que «Desde».';
        }
        if ($amount === null || $amount > Amount::MAX) {
            $errors['amount'] = 'Valor inválido.';
        }
        if ($kmValue === false) {
            $errors['km_included_per_day'] = 'Número inválido.';
        }
        if ($extraKm === null || $extraKm > Amount::MAX) {
            $errors['extra_km_amount'] = 'Valor inválido.';
        }
        if ($deposit === null || $deposit > Amount::MAX) {
            $errors['deposit_amount'] = 'Valor inválido.';
        }

        if ($errors !== []) {
            return [null, $errors];
        }

        // RN-04 dentro do ficheiro: escalões seguidos, contíguos, a começar em 0; só o último aberto.
        $group = "{$plan->id}|{$type}|{$targetId}|".($seasonId ?? 0);
        $state = $this->groups[$group] ?? ['expected' => 0, 'open' => false, 'count' => 0];
        if ($state['count'] >= RatePlanItemRules::MAX_BANDS) {
            return [null, ['from_hours' => 'Máximo de '.RatePlanItemRules::MAX_BANDS.' escalões por preço.']];
        }
        if ($state['open']) {
            return [null, ['from_hours' => 'O escalão anterior deste alvo não tem fim.']];
        }
        if ($from !== $state['expected']) {
            return [null, ['from_hours' => $state['expected'] === 0 ? 'O primeiro escalão tem de começar em 0.' : "Esperado início em {$state['expected']} h (escalões contíguos e por ordem)."]];
        }
        $this->groups[$group] = ['expected' => $to === null ? $state['expected'] : (int) $to, 'open' => $to === null, 'count' => $state['count'] + 1];

        return [[
            'group' => $group, 'rate_plan_id' => $plan->id, 'plan_branch_id' => $plan->branch_id, 'target_type' => $type, 'target_id' => $targetId, 'season_id' => $seasonId,
            'km_included_per_day' => $kmValue, 'extra_km_amount' => $extraKm, 'deposit_amount' => $deposit,
            'band' => ['unit' => $unit, 'from_hours' => $from, 'to_hours' => $to, 'amount' => $amount],
        ], []];
    }

    public function store(array $rows, User $user): void
    {
        $groups = [];
        foreach ($rows as $row) {
            $groups[$row['group']] ??= [...$row, 'bands' => []];
            $groups[$row['group']]['bands'][] = $row['band'];
        }

        // Todos os locks antes de qualquer leitura, por ordem fixa (sem deadlock entre importações).
        // Durante a importação, as alterações manuais de preços destas delegações esperam.
        SinglePriceGuard::lockBranches(array_values(array_map(fn (array $g) => (int) $g['plan_branch_id'], $groups)));

        foreach ($groups as $data) {
            /** @var RatePlan $plan */
            $plan = RatePlan::query()->withoutGlobalScopes()->findOrFail((int) $data['rate_plan_id']);
            $item = RatePlanItem::query()->withoutGlobalScopes()->where('rate_plan_id', $plan->id)
                ->where('target_type', $data['target_type'])->where('target_id', $data['target_id'])
                ->where('season_key', $data['season_id'] ?? 0)->first();

            // Regras do formulário, incl. RN-05 (um só preço activo) via SaveRatePlanItem.
            $this->save->handle($plan, $data, $item);
        }
    }

    /**
     * @param  class-string<BackedEnum>  $enum
     */
    private static function enumValue(string $enum, string $value): ?string
    {
        $key = Str::lower(Str::ascii(trim($value)));
        foreach ($enum::cases() as $case) {
            if (Str::lower((string) $case->value) === $key || (method_exists($case, 'label') && Str::lower(Str::ascii($case->label())) === $key)) {
                return (string) $case->value;
            }
        }

        return null;
    }
}

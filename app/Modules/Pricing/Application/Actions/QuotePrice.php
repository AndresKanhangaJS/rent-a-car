<?php

namespace App\Modules\Pricing\Application\Actions;

use App\Modules\Customers\Application\Actions\CustomerDirectory;
use App\Modules\Fleet\Application\Actions\PricingTargets;
use App\Modules\Pricing\Domain\Enums\AgreementMode;
use App\Modules\Pricing\Domain\Enums\ChargeUnit;
use App\Modules\Pricing\Domain\Enums\RateUnit;
use App\Modules\Pricing\Domain\Enums\SeasonMode;
use App\Modules\Pricing\Domain\Enums\TargetType;
use App\Modules\Pricing\Domain\Models\BranchPricingSettings;
use App\Modules\Pricing\Domain\Models\CorporateAgreement;
use App\Modules\Pricing\Domain\Models\Extra;
use App\Modules\Pricing\Domain\Models\RatePlan;
use App\Modules\Pricing\Domain\Models\RatePlanBand;
use App\Modules\Pricing\Domain\Models\RatePlanItem;
use App\Modules\Pricing\Domain\Models\Season;
use App\Modules\Pricing\Domain\Models\TaxRate;
use App\Modules\Shared\Domain\Money\Amount;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Motor de cotação (RF-10) — API pública para Reservations e Rentals.
 *
 * Regras: prioridade acordo → viatura → modelo → categoria (P11); escalão escolhido pela duração total (P12);
 * blocos de 24 h com tolerância da delegação e horas extra até ao valor de um dia (P13); cálculo dia a dia por época (P14);
 * imposto em vigor na data de levantamento, por linha (RN-09); uma só moeda, a do tarifário (P15).
 * Lê dados de uma delegação explícita (sem depender do utilizador autenticado): a autorização é do chamador.
 *
 * O resultado é uma fotografia: quem o grava não volta a recalcular (RN-11).
 */
class QuotePrice
{
    private const string TZ = 'Africa/Luanda';

    /** Limite técnico da duração de uma cotação (o cálculo é dia a dia; P24). */
    public const int MAX_DAYS = 1100;

    /** @var array<string, TaxRate> */
    private array $taxes = [];

    public function __construct(
        private readonly PricingTargets $targets,
        private readonly CustomerDirectory $customers,
    ) {}

    /**
     * @param  array{branch_id: int, vehicle_id?: int|null, category_id?: int|null, model_id?: int|null, pickup_at: CarbonInterface, return_at: CarbonInterface, extras?: array<int, int>, customer_id?: int|null, manual_discount_bp?: int}  $input
     * @return array<string, mixed>
     */
    public function handle(array $input): array
    {
        $this->taxes = [];
        $branchId = $input['branch_id'];
        $pickup = CarbonImmutable::instance($input['pickup_at'])->setTimezone(self::TZ);
        $return = CarbonImmutable::instance($input['return_at'])->setTimezone(self::TZ);
        $pickupDate = $pickup->toDateString();

        $minutes = (int) $pickup->diffInMinutes($return, false);
        if ($minutes <= 0) {
            self::fail('return_at', 'A devolução tem de ser posterior ao levantamento.');
        }
        if ($minutes > self::MAX_DAYS * 1440) {
            self::fail('return_at', 'A duração máxima de uma cotação é de '.self::MAX_DAYS.' dias.');
        }

        try {
            return $this->calculate($input, $branchId, $pickup, $return, $pickupDate, $minutes);
        } catch (\OverflowException) {
            self::fail('quote', 'O valor calculado é demasiado grande. Verifique os preços e as quantidades.');
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function calculate(array $input, int $branchId, CarbonImmutable $pickup, CarbonImmutable $return, string $pickupDate, int $minutes): array
    {

        $agreement = $this->agreement($branchId, $input['customer_id'] ?? null, $pickupDate);
        [$item, $targetType] = $this->resolveItem($branchId, $this->candidates($branchId, $input), $agreement, $pickupDate);
        $plan = $item->plan;

        // P13: blocos de 24 h a partir do levantamento; tolerância sem custo; horas extra arredondadas para cima.
        $grace = (int) (BranchPricingSettings::query()->withoutGlobalScopes()->whereKey($branchId)->value('grace_minutes') ?? 0);
        $fullDays = intdiv($minutes, 1440);
        $remainder = $minutes % 1440;
        $extraHours = $remainder <= $grace ? 0 : (int) ceil($remainder / 60);
        $totalHours = $fullDays * 24 + $extraHours;
        $totalHours = max(1, $totalHours);

        if (($plan->min_hours !== null && $totalHours < $plan->min_hours) || ($plan->max_hours !== null && $totalHours > $plan->max_hours)) {
            self::fail('return_at', 'A duração está fora dos limites do tarifário.');
        }

        $band = $this->band($item, $totalHours);
        $seasons = Season::query()->withoutGlobalScopes()->where('branch_id', $branchId)->where('is_active', true)
            ->orderByDesc('priority')->orderByDesc('id')->get();
        $seasonItems = RatePlanItem::query()->withoutGlobalScopes()->with('bands')
            ->where('rate_plan_id', $plan->id)->where('target_type', $item->target_type)->where('target_id', $item->target_id)
            ->whereNotNull('season_id')->get()->keyBy('season_id');

        $lines = [];

        if ($band->unit === RateUnit::Hour) {
            [$rate, $label] = $this->rate($item, $seasonItems, $seasons, $pickupDate, $totalHours, RateUnit::Hour);
            $lines[] = $this->line('rental', "Aluguer de {$totalHours} h{$label}", $totalHours, $rate, Amount::mul($rate, $totalHours), $plan->tax_code);
            $chargeableDays = 1;
        } else {
            $days = max(1, $fullDays);
            $hoursAfterDays = $fullDays === 0 ? 0 : $extraHours;
            $lines = [...$lines, ...$this->dayLines($item, $seasonItems, $seasons, $pickup, $days, $totalHours, $plan->tax_code)];

            if ($hoursAfterDays > 0) {
                $returnDate = $pickup->addDays($days)->toDateString();
                [$daily] = $this->rate($item, $seasonItems, $seasons, $returnDate, $totalHours, null);
                $hourly = $this->hourlyRate($item, $seasonItems, $seasons, $returnDate);
                $amount = $hourly === null ? $daily : min($daily, $hourly * $hoursAfterDays);
                $lines[] = $this->line('rental', $hourly === null || $amount === $daily ? 'Horas extra (cobradas como 1 dia)' : "Horas extra ({$hoursAfterDays} h)", $hoursAfterDays, $hourly, $amount, $plan->tax_code);
            }

            $chargeableDays = $days + ($hoursAfterDays > 0 ? 1 : 0);
        }

        $extraLines = $this->extraLines($branchId, $input['extras'] ?? [], $plan, $chargeableDays, $totalHours);
        $discountLines = $this->discountLines($agreement, $lines, $extraLines, $plan);
        $manualLines = $this->manualDiscountLines((int) ($input['manual_discount_bp'] ?? 0), [...$lines, ...$discountLines, ...$extraLines], $plan);
        $lines = [...$lines, ...$discountLines, ...$extraLines, ...$manualLines];

        $lines = array_map(fn (array $l) => $this->tax($l, $plan, $pickupDate), $lines);

        $unlimited = $agreement?->unlimited_km === true
            || ($agreement?->km_included_per_day === null && $item->km_included_per_day === null);
        $kmPerDay = $agreement !== null && $agreement->km_included_per_day !== null ? $agreement->km_included_per_day : $item->km_included_per_day;

        return [
            'currency' => $plan->currency,
            'branch_id' => $branchId,
            'pickup_at' => $pickup->utc()->toIso8601String(),
            'return_at' => $return->utc()->toIso8601String(),
            'duration' => ['minutes' => $minutes, 'full_days' => $fullDays, 'extra_hours' => $extraHours, 'total_hours' => $totalHours, 'chargeable_days' => $chargeableDays, 'grace_minutes' => $grace],
            'rate_plan' => ['id' => $plan->id, 'code' => $plan->code, 'name' => $plan->name, 'prices_include_tax' => $plan->prices_include_tax],
            // Fotografia: os escalões são substituídos em bloco, por isso guardam-se os valores e a versão do item (RN-11).
            'price_item' => [
                'id' => $item->id, 'target_type' => $targetType->value, 'target_id' => $item->target_id, 'version' => $item->updated_at?->toIso8601String(),
                'band' => ['unit' => $band->unit->value, 'from_hours' => $band->from_hours, 'to_hours' => $band->to_hours, 'amount' => $band->amount],
            ],
            'agreement' => $agreement === null ? null : ['id' => $agreement->id, 'code' => $agreement->code, 'mode' => $agreement->mode->value],
            'lines' => $lines,
            'subtotal' => array_sum(array_column($lines, 'net')),
            'tax_total' => array_sum(array_column($lines, 'tax')),
            'total' => array_sum(array_column($lines, 'gross')),
            'deposit' => $this->deposit($agreement, $item, $plan),
            'mileage' => [
                'unlimited' => $unlimited,
                'included_km' => $unlimited ? null : (int) $kmPerDay * $chargeableDays,
                'km_per_day' => $unlimited ? null : (int) $kmPerDay,
                'extra_km_amount' => $unlimited ? 0 : $item->extra_km_amount,
            ],
            // Contratos (spec Contratos C2): valores do atraso na data de devolução, na convenção do tarifário.
            'late_rates' => $this->lateRates($item, $seasonItems, $seasons, $return->toDateString(), $totalHours) + ['tax_code' => $plan->tax_code],
            'calculated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<array{0: TargetType, 1: int}>
     */
    private function candidates(int $branchId, array $input): array
    {
        if (($input['vehicle_id'] ?? null) !== null) {
            $vehicle = $this->targets->vehicle((int) $input['vehicle_id'], $branchId)
                ?? self::fail('vehicle_id', 'Viatura inexistente nesta delegação.');

            return [[TargetType::Vehicle, $vehicle['id']], [TargetType::Model, $vehicle['model_id']], [TargetType::Category, $vehicle['category_id']]];
        }
        if (($input['model_id'] ?? null) !== null) {
            // Reserva por modelo dentro de uma categoria: sem preço do modelo, usa o da categoria.
            $candidates = [[TargetType::Model, (int) $input['model_id']]];
            if (($input['category_id'] ?? null) !== null) {
                $candidates[] = [TargetType::Category, (int) $input['category_id']];
            }

            return $candidates;
        }
        if (($input['category_id'] ?? null) !== null) {
            return [[TargetType::Category, (int) $input['category_id']]];
        }

        self::fail('vehicle_id', 'Indique a viatura ou a categoria.');
    }

    private function agreement(int $branchId, ?int $customerId, string $date): ?CorporateAgreement
    {
        if ($customerId === null) {
            return null;
        }

        $customer = $this->customers->handle([$customerId])[$customerId] ?? null;
        if ($customer === null || $customer['branch_id'] !== $branchId) {
            self::fail('customer_id', 'Cliente inexistente nesta delegação.');
        }

        // RN-10: só se aplica dentro da vigência.
        return CorporateAgreement::query()->withoutGlobalScopes()->with('ratePlan')
            ->where('branch_id', $branchId)->where('customer_id', $customerId)
            ->applicableOn($date)->orderByDesc('valid_from')->orderByDesc('id')->first();
    }

    /**
     * P11: acordo (tarifário próprio) → viatura → modelo → categoria. Só um preço activo por alvo (RN-05).
     *
     * @param  list<array{0: TargetType, 1: int}>  $candidates
     * @return array{0: RatePlanItem, 1: TargetType}
     */
    private function resolveItem(int $branchId, array $candidates, ?CorporateAgreement $agreement, string $date): array
    {
        $agreementPlan = $agreement?->mode === AgreementMode::RatePlan ? $agreement->ratePlan : null;

        // O tarifário do acordo aplica-se só a esse cliente, mesmo que esteja inactivo para uso geral; conta a sua vigência.
        if ($agreementPlan !== null && $agreementPlan->valid_from->toDateString() <= $date
            && ($agreementPlan->valid_to === null || $agreementPlan->valid_to->toDateString() >= $date)) {
            foreach ($candidates as [$type, $id]) {
                $item = $this->baseItem($branchId, $type, $id)->where('rate_plan_id', $agreementPlan->id)->first();
                if ($item !== null) {
                    return [$item, $type];
                }
            }
        }

        foreach ($candidates as [$type, $id]) {
            $item = $this->baseItem($branchId, $type, $id)->whereHas('plan', fn ($q) => $q->withoutGlobalScopes()->applicableOn($date))
                ->orderByDesc('id')->first();
            if ($item !== null) {
                return [$item, $type];
            }
        }

        self::fail('quote', 'Não existe preço configurado para esta viatura nas datas indicadas.');
    }

    /**
     * @return Builder<RatePlanItem>
     */
    private function baseItem(int $branchId, TargetType $type, int $id): Builder
    {
        return RatePlanItem::query()->withoutGlobalScopes()->with(['bands', 'plan' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('branch_id', $branchId)->where('target_type', $type)->where('target_id', $id)->where('season_key', 0);
    }

    private function band(RatePlanItem $item, int $hours): RatePlanBand
    {
        return $item->bands->first(fn (RatePlanBand $b) => $b->contains($hours))
            ?? self::fail('quote', 'Não existe escalão de preço para esta duração.');
    }

    /**
     * Preço diário (ou horário, para `$unit` = Hour) de uma data, com a época aplicável (P14).
     *
     * @param  Collection<int, RatePlanItem>  $seasonItems
     * @param  Collection<int, Season>  $seasons
     * @return array{0: int, 1: string, 2: RatePlanBand, 3: int} valor, rótulo da época, escalão, ajuste (bp)
     */
    private function rate(RatePlanItem $item, Collection $seasonItems, Collection $seasons, string $date, int $totalHours, ?RateUnit $unit): array
    {
        $season = $seasons->first(fn (Season $s) => $s->covers($date));
        $source = $item;
        $adjust = 0;
        $label = '';

        if ($season !== null && $season->mode === SeasonMode::OwnPrices && $seasonItems->has($season->id)) {
            $source = $seasonItems->get($season->id);
            $label = " ({$season->name})";
        } elseif ($season !== null && $season->mode === SeasonMode::Percent && ($season->adjustment_bp ?? 0) !== 0) {
            $adjust = (int) $season->adjustment_bp;
            $label = " ({$season->name} ".($adjust > 0 ? '+' : '').self::bp($adjust).')';
        }

        /** @var RatePlanItem $source */
        $band = $source->bands->first(fn (RatePlanBand $b) => $b->contains($totalHours)) ?? $this->band($item, $totalHours);

        if ($unit === RateUnit::Hour || $band->unit === RateUnit::Hour) {
            return [Amount::adjust($band->amount, $adjust), $label, $band, $adjust];
        }

        // Equivalente diário (semana ÷ 7, mês ÷ 30) — P12.
        return [Amount::mulDiv($band->amount, 10_000 + $adjust, $band->unit->days() * 10_000), $label, $band, $adjust];
    }

    /**
     * Valor de um dia e de uma hora de atraso (P13): dia ao equivalente diário do escalão (no mínimo o de 24 h),
     * hora ao preço horário, se existir.
     *
     * @param  Collection<int, RatePlanItem>  $seasonItems
     * @param  Collection<int, Season>  $seasons
     * @return array{daily: int, hourly: int|null}
     */
    private function lateRates(RatePlanItem $item, Collection $seasonItems, Collection $seasons, string $date, int $totalHours): array
    {
        $hourly = $this->hourlyRate($item, $seasonItems, $seasons, $date);
        try {
            [$daily, , $band] = $this->rate($item, $seasonItems, $seasons, $date, max(24, $totalHours), null);
            if ($band->unit === RateUnit::Hour) {
                $daily = Amount::mul($daily, 24);
            }
        } catch (ValidationException) {
            $daily = Amount::mul((int) $hourly, 24); // tarifário só horário, sem escalão de 24 h
        }

        return ['daily' => $daily, 'hourly' => $hourly];
    }

    /**
     * @param  Collection<int, RatePlanItem>  $seasonItems
     * @param  Collection<int, Season>  $seasons
     */
    private function hourlyRate(RatePlanItem $item, Collection $seasonItems, Collection $seasons, string $date): ?int
    {
        $season = $seasons->first(fn (Season $s) => $s->covers($date));
        $source = $season?->mode === SeasonMode::OwnPrices && $seasonItems->has($season->id) ? $seasonItems->get($season->id) : $item;
        $adjust = $season?->mode === SeasonMode::Percent ? (int) ($season->adjustment_bp ?? 0) : 0;

        /** @var RatePlanItem $source */
        $hourly = $source->bands->first(fn (RatePlanBand $b) => $b->unit === RateUnit::Hour)
            ?? $item->bands->first(fn (RatePlanBand $b) => $b->unit === RateUnit::Hour);

        return $hourly === null ? null : Amount::adjust($hourly->amount, $adjust);
    }

    /**
     * Dia a dia, agrupando dias consecutivos com o mesmo preço; o valor de cada grupo é calculado de uma vez
     * (ex.: 14 dias num escalão semanal = exactamente 2 semanas).
     *
     * @param  Collection<int, RatePlanItem>  $seasonItems
     * @param  Collection<int, Season>  $seasons
     * @return list<array<string, mixed>>
     */
    private function dayLines(RatePlanItem $item, Collection $seasonItems, Collection $seasons, CarbonImmutable $pickup, int $days, int $totalHours, string $taxCode): array
    {
        $groups = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $pickup->addDays($i)->toDateString();
            [$daily, $label, $band, $adjust] = $this->rate($item, $seasonItems, $seasons, $date, $totalHours, null);
            $last = array_key_last($groups);
            if ($last !== null && $groups[$last]['band']->id === $band->id && $groups[$last]['adjust'] === $adjust) {
                $groups[$last]['days']++;
            } else {
                $groups[] = ['band' => $band, 'adjust' => $adjust, 'days' => 1, 'daily' => $daily, 'label' => $label];
            }
        }

        $lines = [];
        foreach ($groups as $g) {
            $amount = Amount::mulDiv(Amount::mul($g['band']->amount, $g['days']), 10_000 + $g['adjust'], max(1, $g['band']->unit->days()) * 10_000);
            $lines[] = $this->line('rental', "Aluguer de {$g['days']} ".($g['days'] === 1 ? 'dia' : 'dias').$g['label'], $g['days'], $g['daily'], $amount, $taxCode);
        }

        return $lines;
    }

    /**
     * @param  array<int|string, mixed>  $requested  extra_id => quantidade
     * @return list<array<string, mixed>>
     */
    private function extraLines(int $branchId, array $requested, RatePlan $plan, int $days, int $hours): array
    {
        $requested = array_filter(array_map('intval', $requested), fn (int $q) => $q > 0);
        if ($requested === []) {
            return [];
        }

        $extras = Extra::query()->withoutGlobalScopes()->where('branch_id', $branchId)->where('is_active', true)
            ->whereIn('id', array_keys($requested))->get()->keyBy('id');

        $lines = [];
        foreach ($requested as $id => $quantity) {
            $extra = $extras->get($id) ?? self::fail('extras', 'Extra inexistente ou inactivo nesta delegação.');
            if ($extra->currency !== $plan->currency) {
                self::fail('extras', "O extra {$extra->name} está noutra moeda ({$extra->currency}).");
            }
            if ($quantity > $extra->max_quantity) {
                self::fail('extras', "Quantidade máxima de {$extra->name}: {$extra->max_quantity}.");
            }

            $units = match ($extra->charge_unit) {
                ChargeUnit::Rental => 1,
                ChargeUnit::Day => $days,
                ChargeUnit::Hour => $hours,
            };
            $amount = Amount::mul($extra->amount, $units, $quantity);
            if ($extra->max_amount !== null) {
                $amount = min($amount, Amount::mul($extra->max_amount, $quantity));
            }

            $lines[] = $this->line('extra', $extra->name.($quantity > 1 ? " × {$quantity}" : ''), $units * $quantity, $extra->amount, $amount, $extra->tax_code ?? $plan->tax_code, $extra->id);
        }

        return $lines;
    }

    /**
     * Desconto do acordo sobre o aluguer e, se o acordo o disser, também sobre os extras (P19).
     * Uma linha por código de imposto, para o imposto do desconto ficar certo.
     *
     * @param  list<array<string, mixed>>  $rentalLines
     * @param  list<array<string, mixed>>  $extraLines
     * @return list<array<string, mixed>>
     */
    private function discountLines(?CorporateAgreement $agreement, array $rentalLines, array $extraLines, RatePlan $plan): array
    {
        if ($agreement?->mode !== AgreementMode::Discount || ($agreement->discount_bp ?? 0) <= 0) {
            return [];
        }

        $base = [];
        foreach ([...$rentalLines, ...($agreement->discount_includes_extras ? $extraLines : [])] as $line) {
            $code = (string) $line['tax_code'];
            $base[$code] = ($base[$code] ?? 0) + (int) $line['amount'];
        }

        $label = 'Desconto acordo '.$agreement->code.' ('.self::bp((int) $agreement->discount_bp).')';
        $lines = [];
        foreach ($base as $code => $amount) {
            $discount = Amount::percent($amount, (int) $agreement->discount_bp);
            if ($discount > 0) {
                $suffix = count($base) > 1 && $code !== $plan->tax_code ? " sobre extras {$code}" : '';
                $lines[] = $this->line('discount', $label.$suffix, 1, null, -$discount, $code);
            }
        }

        return $lines;
    }

    /**
     * Desconto manual do balcão (Reservas RN-14, Preços P16): sobre aluguer, extras e desconto do acordo,
     * antes de imposto, uma linha por código de imposto. O limite por papel é validado por quem chama.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function manualDiscountLines(int $bp, array $lines, RatePlan $plan): array
    {
        if ($bp <= 0) {
            return [];
        }
        if ($bp > 10_000) {
            self::fail('manual_discount_bp', 'Desconto inválido.');
        }

        $base = [];
        foreach ($lines as $line) {
            $code = (string) $line['tax_code'];
            $base[$code] = ($base[$code] ?? 0) + (int) $line['amount'];
        }

        $label = 'Desconto manual ('.self::bp($bp).')';
        $result = [];
        foreach ($base as $code => $amount) {
            $discount = Amount::percent(max(0, $amount), $bp);
            if ($discount > 0) {
                $suffix = count($base) > 1 && $code !== $plan->tax_code ? " sobre {$code}" : '';
                $result[] = $this->line('discount', $label.$suffix, 1, null, -$discount, $code);
            }
        }

        return $result;
    }

    /** Caução: a do acordo substitui a do preço, desde que esteja na mesma moeda. */
    private function deposit(?CorporateAgreement $agreement, RatePlanItem $item, RatePlan $plan): int
    {
        if ($agreement === null || $agreement->deposit_amount === null) {
            return $item->deposit_amount;
        }
        if ($agreement->currency !== $plan->currency) {
            self::fail('quote', "A caução do acordo {$agreement->code} está em {$agreement->currency} e o tarifário em {$plan->currency}.");
        }

        return $agreement->deposit_amount;
    }

    /**
     * @return array<string, mixed>
     */
    private function line(string $type, string $description, int $quantity, ?int $unitAmount, int $amount, string $taxCode, ?int $extraId = null): array
    {
        return ['type' => $type, 'description' => $description, 'quantity' => $quantity, 'unit_amount' => $unitAmount, 'amount' => $amount, 'tax_code' => $taxCode, 'extra_id' => $extraId];
    }

    /**
     * RN-09: imposto por linha, taxa em vigor na data de levantamento.
     *
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function tax(array $line, RatePlan $plan, string $date): array
    {
        $code = (string) $line['tax_code'];
        $rate = $this->taxes[$code] ??= TaxRate::inForce($code, $date)
            ?? self::fail('quote', 'Não existe taxa de imposto em vigor para a data de levantamento.');

        $amount = (int) $line['amount'];
        if ($plan->prices_include_tax) {
            $net = Amount::mulDiv($amount, 10_000, 10_000 + $rate->rate_bp);
            $gross = $amount;
        } else {
            $net = $amount;
            $gross = $amount + Amount::percent($amount, $rate->rate_bp);
        }

        return [...$line, 'tax_rate_bp' => $rate->rate_bp, 'net' => $net, 'tax' => $gross - $net, 'gross' => $gross];
    }

    private static function bp(int $bp): string
    {
        return rtrim(rtrim(number_format($bp / 100, 2, ',', ''), '0'), ',').' %';
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}

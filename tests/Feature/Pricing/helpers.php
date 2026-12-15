<?php

use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Pricing\Application\Actions\QuotePrice;
use App\Modules\Pricing\Domain\Models\RatePlan;
use App\Modules\Pricing\Domain\Models\RatePlanItem;
use App\Modules\Pricing\Domain\Models\TaxRate;
use Carbon\CarbonImmutable;

function taxIva(int $bp = 1400): TaxRate
{
    return TaxRate::query()->firstOrCreate(['code' => 'IVA', 'valid_from' => '2020-01-01'], ['name' => 'IVA taxa geral', 'rate_bp' => $bp]);
}

/** Valores em kwanzas inteiros → cêntimos. */
function kz(int|float $value): int
{
    return (int) round($value * 100);
}

/**
 * @param  list<array{0: string, 1: int, 2: int|null, 3: int}>  $bands  [unidade, desde h, até h, valor em Kz]
 */
function priceItem(RatePlan $plan, string $type, int $targetId, array $bands, array $attributes = []): RatePlanItem
{
    $item = RatePlanItem::query()->create([
        'rate_plan_id' => $plan->id, 'branch_id' => $plan->branch_id, 'target_type' => $type, 'target_id' => $targetId, ...$attributes,
    ]);
    foreach ($bands as [$unit, $from, $to, $amount]) {
        $item->bands()->create(['unit' => $unit, 'from_hours' => $from, 'to_hours' => $to, 'amount' => kz($amount)]);
    }

    return $item;
}

/** Tabela base do teste: hora 3.000; 1–2 d 20.000/dia; 3–6 d 18.000/dia; 7+ d 100.000/semana. */
function standardBands(): array
{
    return [['hour', 0, 24, 3000], ['day', 24, 72, 20000], ['day', 72, 168, 18000], ['week', 168, null, 100000]];
}

/** @return array{0: Branch, 1: RatePlan, 2: VehicleCategory} */
function pricingSetup(array $planAttributes = []): array
{
    taxIva();
    $branch = Branch::factory()->create();
    $category = VehicleCategory::factory()->create();
    $plan = RatePlan::factory()->create(['branch_id' => $branch->id, ...$planAttributes]);
    priceItem($plan, 'category', $category->id, standardBands(), ['km_included_per_day' => 200, 'extra_km_amount' => kz(150), 'deposit_amount' => kz(150000)]);

    return [$branch, $plan, $category];
}

/** Datas na hora de Luanda («2027-03-01 10:00»). */
function quote(Branch $branch, array $target, string $pickup, string $return, array $extra = []): array
{
    return app(QuotePrice::class)->handle([
        'branch_id' => $branch->id, ...$target,
        'pickup_at' => CarbonImmutable::parse($pickup, 'Africa/Luanda'),
        'return_at' => CarbonImmutable::parse($return, 'Africa/Luanda'),
        ...$extra,
    ]);
}

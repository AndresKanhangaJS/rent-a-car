<?php

use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Fleet\Domain\Models\VehicleModel;
use App\Modules\Pricing\Domain\Models\BranchPricingSettings;
use App\Modules\Pricing\Domain\Models\CorporateAgreement;
use App\Modules\Pricing\Domain\Models\Currency;
use App\Modules\Pricing\Domain\Models\Extra;
use App\Modules\Pricing\Domain\Models\RatePlan;
use App\Modules\Pricing\Domain\Models\Season;
use App\Modules\Pricing\Domain\Models\TaxRate;
use Illuminate\Validation\ValidationException;

// T-02 / CA-03 — P12: a duração total escolhe o escalão, aplicado a todo o período.
test('band is chosen by total duration', function () {
    [$branch, , $category] = pricingSetup();

    $q = quote($branch, ['category_id' => $category->id], '2027-03-01 10:00', '2027-03-05 10:00');

    expect($q['total'])->toBe(kz(72000))
        ->and($q['duration']['chargeable_days'])->toBe(4)
        ->and($q['lines'][0]['description'])->toBe('Aluguer de 4 dias')
        ->and($q['currency'])->toBe('AOA');

    // 2 dias → escalão 1–2 d; 14 dias → exactamente 2 semanas; 10 dias → semana ÷ 7 por dia.
    expect(quote($branch, ['category_id' => $category->id], '2027-03-01 10:00', '2027-03-03 10:00')['total'])->toBe(kz(40000))
        ->and(quote($branch, ['category_id' => $category->id], '2027-03-01 10:00', '2027-03-15 10:00')['total'])->toBe(kz(200000))
        ->and(quote($branch, ['category_id' => $category->id], '2027-03-01 10:00', '2027-03-11 10:00')['total'])->toBe(142857_14);
});

// T-03 / CA-04 — P13: tolerância e horas extra até ao máximo de um dia.
test('grace period and extra hours', function () {
    [$branch, , $category] = pricingSetup();
    BranchPricingSettings::query()->create(['branch_id' => $branch->id, 'grace_minutes' => 59]);
    $target = ['category_id' => $category->id];

    expect(quote($branch, $target, '2027-03-01 10:00', '2027-03-02 10:50')['total'])->toBe(kz(20000));

    $q = quote($branch, $target, '2027-03-01 10:00', '2027-03-02 12:00');
    expect($q['total'])->toBe(kz(20000 + 2 * 3000))
        ->and($q['duration']['extra_hours'])->toBe(2)
        ->and($q['lines'][1]['description'])->toBe('Horas extra (2 h)');

    // 10 h extra = 30.000 > 1 dia → cobra 1 dia (20.000).
    expect(quote($branch, $target, '2027-03-01 10:00', '2027-03-02 20:00')['total'])->toBe(kz(40000));

    // Aluguer à hora: 5 h × 3.000.
    expect(quote($branch, $target, '2027-03-01 10:00', '2027-03-01 15:00')['total'])->toBe(kz(15000));
});

// T-04 / CA-05 — P14: dia a dia, com época anual que atravessa o ano.
test('seasons apply day by day', function () {
    [$branch, , $category] = pricingSetup();
    Season::factory()->create(['branch_id' => $branch->id, 'name' => 'Natal', 'starts_on' => '2026-12-20', 'ends_on' => '2027-01-05', 'recurs_yearly' => true, 'adjustment_bp' => 2000]);

    // 18/12 a 22/12 (4 dias, escalão 3–6 d = 18.000): 18 e 19 normais, 20 e 21 com +20 %.
    $q = quote($branch, ['category_id' => $category->id], '2027-12-18 10:00', '2027-12-22 10:00');

    expect($q['total'])->toBe(kz(2 * 18000 + 2 * 21600))
        ->and(array_column($q['lines'], 'description'))->toBe(['Aluguer de 2 dias', 'Aluguer de 2 dias (Natal +20 %)']);

    // Viragem de ano (anual): 3/1 coberto, 6/1 não.
    $q = quote($branch, ['category_id' => $category->id], '2028-01-04 10:00', '2028-01-07 10:00');
    expect($q['total'])->toBe(kz(2 * 21600 + 18000));
});

test('season with own prices uses its own bands', function () {
    [$branch, $plan, $category] = pricingSetup();
    $season = Season::factory()->create(['branch_id' => $branch->id, 'name' => 'Feriado', 'starts_on' => '2027-03-02', 'ends_on' => '2027-03-02', 'mode' => 'own_prices', 'adjustment_bp' => null]);
    priceItem($plan, 'category', $category->id, [['hour', 0, 24, 5000], ['day', 24, null, 30000]], ['season_id' => $season->id]);

    $q = quote($branch, ['category_id' => $category->id], '2027-03-01 10:00', '2027-03-04 10:00');

    expect($q['total'])->toBe(kz(18000 + 30000 + 18000));
});

// T-01 / CA-02 — P11: viatura > modelo > categoria.
test('vehicle price beats model and category', function () {
    [$branch, $plan, $category] = pricingSetup();
    $model = VehicleModel::factory()->create();
    $vehicle = vehicleIn($branch, ['category_id' => $category->id, 'model_id' => $model->id]);
    $other = vehicleIn($branch, ['category_id' => $category->id, 'model_id' => $model->id]);

    priceItem($plan, 'model', $model->id, [['day', 0, null, 25000]]);
    priceItem($plan, 'vehicle', $vehicle->id, [['day', 0, null, 40000]]);

    expect(quote($branch, ['vehicle_id' => $vehicle->id], '2027-03-01 10:00', '2027-03-02 10:00')['price_item']['target_type'])->toBe('vehicle')
        ->and(quote($branch, ['vehicle_id' => $vehicle->id], '2027-03-01 10:00', '2027-03-02 10:00')['total'])->toBe(kz(40000))
        ->and(quote($branch, ['vehicle_id' => $other->id], '2027-03-01 10:00', '2027-03-02 10:00')['total'])->toBe(kz(25000));
});

// T-05 / CA-06 / CA-07
test('mileage, deposit and extras with cap', function () {
    [$branch, , $category] = pricingSetup();
    $seat = Extra::query()->create(['branch_id' => $branch->id, 'code' => 'CAD', 'name' => 'Cadeira de criança', 'charge_unit' => 'day', 'amount' => kz(2500), 'max_amount' => kz(15000), 'max_quantity' => 2]);
    $airport = Extra::query()->create(['branch_id' => $branch->id, 'code' => 'AER', 'name' => 'Taxa de aeroporto', 'charge_unit' => 'rental', 'amount' => kz(5000)]);

    $q = quote($branch, ['category_id' => $category->id], '2027-03-01 10:00', '2027-03-11 10:00', ['extras' => [$seat->id => 2, $airport->id => 1]]);

    $extras = collect($q['lines'])->where('type', 'extra')->pluck('amount', 'description');
    expect($extras->all())->toBe(['Cadeira de criança × 2' => kz(30000), 'Taxa de aeroporto' => kz(5000)])
        ->and($q['mileage'])->toBe(['unlimited' => false, 'included_km' => 2000, 'km_per_day' => 200, 'extra_km_amount' => kz(150)])
        ->and($q['deposit'])->toBe(kz(150000));

    expect(fn () => quote($branch, ['category_id' => $category->id], '2027-03-01 10:00', '2027-03-02 10:00', ['extras' => [$airport->id => 2]]))
        ->toThrow(ValidationException::class, 'Quantidade máxima de Taxa de aeroporto: 1.');
});

// T-06 / CA-08 — RN-09
test('tax included or added, per line, rate in force at pickup', function () {
    [$branch, $plan, $category] = pricingSetup();
    $target = ['category_id' => $category->id];

    // 4 dias × 18.000 = 72.000 com IVA incluído (14 %).
    $q = quote($branch, $target, '2027-03-01 10:00', '2027-03-05 10:00');
    expect($q['subtotal'] + $q['tax_total'])->toBe($q['total'])
        ->and($q['subtotal'])->toBe(6315789)
        ->and($q['tax_total'])->toBe(884211);

    $plan->update(['prices_include_tax' => false]);
    $q = quote($branch, $target, '2027-03-01 10:00', '2027-03-05 10:00');
    expect($q['subtotal'])->toBe(kz(72000))->and($q['tax_total'])->toBe(kz(10080))->and($q['total'])->toBe(kz(82080));

    // Nova taxa em vigor a partir de 2028.
    TaxRate::query()->create(['code' => 'IVA', 'name' => 'IVA 2028', 'rate_bp' => 1600, 'valid_from' => '2028-01-01']);
    expect(quote($branch, $target, '2028-03-01 10:00', '2028-03-05 10:00')['lines'][0]['tax_rate_bp'])->toBe(1600)
        ->and(quote($branch, $target, '2027-12-01 10:00', '2027-12-05 10:00')['lines'][0]['tax_rate_bp'])->toBe(1400);
});

// T-07 / CA-09 — RN-10
test('corporate discount applies only inside validity; agreement may override deposit and km', function () {
    [$branch, , $category] = pricingSetup();
    $company = Customer::factory()->company()->create(['branch_id' => $branch->id]);
    CorporateAgreement::query()->create([
        'branch_id' => $branch->id, 'customer_id' => $company->id, 'code' => 'EMP-01', 'valid_from' => '2027-01-01', 'valid_to' => '2027-06-30',
        'mode' => 'discount', 'discount_bp' => 1000, 'deposit_amount' => 0, 'unlimited_km' => true,
    ]);
    $target = ['category_id' => $category->id];

    $q = quote($branch, $target, '2027-03-01 10:00', '2027-03-05 10:00', ['customer_id' => $company->id]);
    expect($q['total'])->toBe(kz(72000 - 7200))
        ->and($q['agreement']['code'])->toBe('EMP-01')
        ->and($q['deposit'])->toBe(0)
        ->and($q['mileage']['unlimited'])->toBeTrue();

    $q = quote($branch, $target, '2027-07-01 10:00', '2027-07-05 10:00', ['customer_id' => $company->id]);
    expect($q['total'])->toBe(kz(72000))->and($q['agreement'])->toBeNull();
});

test('corporate rate plan has priority even when inactive for general use', function () {
    [$branch, , $category] = pricingSetup();
    $company = Customer::factory()->company()->create(['branch_id' => $branch->id]);
    $own = RatePlan::factory()->create(['branch_id' => $branch->id, 'is_active' => false]);
    priceItem($own, 'category', $category->id, [['day', 0, null, 15000]]);
    CorporateAgreement::query()->create(['branch_id' => $branch->id, 'customer_id' => $company->id, 'code' => 'EMP-02', 'valid_from' => '2027-01-01', 'mode' => 'rate_plan', 'rate_plan_id' => $own->id]);

    expect(quote($branch, ['category_id' => $category->id], '2027-03-01 10:00', '2027-03-03 10:00', ['customer_id' => $company->id])['total'])->toBe(kz(30000))
        ->and(quote($branch, ['category_id' => $category->id], '2027-03-01 10:00', '2027-03-03 10:00')['total'])->toBe(kz(40000));
});

// T-11 / CA-12
test('missing price or tax fails with a clear message, never zero', function () {
    [$branch, $plan, $category] = pricingSetup();

    expect(fn () => quote($branch, ['category_id' => $category->id + 999], '2027-03-01 10:00', '2027-03-02 10:00'))
        ->toThrow(ValidationException::class, 'Não existe preço configurado para esta viatura nas datas indicadas.');

    $plan->update(['valid_to' => '2027-01-31']);
    expect(fn () => quote($branch, ['category_id' => $category->id], '2027-03-01 10:00', '2027-03-02 10:00'))
        ->toThrow(ValidationException::class, 'Não existe preço configurado');

    $plan->update(['valid_to' => null, 'tax_code' => 'OUTRO']);
    expect(fn () => quote($branch, ['category_id' => $category->id], '2027-03-01 10:00', '2027-03-02 10:00'))
        ->toThrow(ValidationException::class, 'Não existe taxa de imposto em vigor para a data de levantamento.');
});

// CA-14 — P15
test('quote is in the plan currency; extras in another currency are refused', function () {
    taxIva();
    Currency::query()->create(['code' => 'USD', 'name' => 'Dólar', 'symbol' => 'US$', 'decimals' => 2]);
    [$branch, , $category] = pricingSetup(['currency' => 'USD']);
    $extra = Extra::query()->create(['branch_id' => $branch->id, 'code' => 'GPS', 'name' => 'GPS', 'charge_unit' => 'day', 'amount' => kz(1000)]);

    expect(quote($branch, ['category_id' => $category->id], '2027-03-01 10:00', '2027-03-02 10:00')['currency'])->toBe('USD');
    expect(fn () => quote($branch, ['category_id' => $category->id], '2027-03-01 10:00', '2027-03-02 10:00', ['extras' => [$extra->id => 1]]))
        ->toThrow(ValidationException::class, 'O extra GPS está noutra moeda (AOA).');
});

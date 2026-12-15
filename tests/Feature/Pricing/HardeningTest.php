<?php

use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Pricing\Application\Actions\QuotePrice;
use App\Modules\Pricing\Domain\Models\BranchPricingSettings;
use App\Modules\Pricing\Domain\Models\CorporateAgreement;
use App\Modules\Pricing\Domain\Models\Currency;
use App\Modules\Pricing\Domain\Models\Extra;
use App\Modules\Pricing\Domain\Models\RatePlan;
use App\Modules\Pricing\Domain\Models\TaxRate;
use App\Modules\Shared\Domain\Money\Amount;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/** Testes das correcções da revisão de segurança e de BD. */
function discountAgreement(int $branchId, int $customerId, array $attributes = []): CorporateAgreement
{
    return CorporateAgreement::query()->create([
        'branch_id' => $branchId, 'customer_id' => $customerId, 'code' => 'EMP-01', 'valid_from' => '2027-01-01',
        'mode' => 'discount', 'discount_bp' => 1000, ...$attributes,
    ]);
}

// P19: o acordo diz se o desconto também se aplica aos extras.
test('agreement discount covers extras only when configured', function (bool $includesExtras, int|float $expected) {
    [$branch, , $category] = pricingSetup();
    $company = Customer::factory()->company()->create(['branch_id' => $branch->id]);
    discountAgreement($branch->id, $company->id, ['discount_includes_extras' => $includesExtras]);
    $extra = Extra::query()->create(['branch_id' => $branch->id, 'code' => 'AER', 'name' => 'Taxa de aeroporto', 'charge_unit' => 'rental', 'currency' => 'AOA', 'amount' => kz(10000)]);

    $q = quote($branch, ['category_id' => $category->id], '2027-03-01 10:00', '2027-03-05 10:00', ['customer_id' => $company->id, 'extras' => [$extra->id => 1]]);

    expect($q['total'])->toBe(kz($expected));
})->with([
    'só o aluguer' => [false, 72000 - 7200 + 10000],
    'aluguer e extras' => [true, (72000 + 10000) * 0.9],
]);

test('discount on extras with another tax code gets its own line', function () {
    [$branch, , $category] = pricingSetup();
    TaxRate::query()->create(['code' => 'ISENTO', 'name' => 'Isento', 'rate_bp' => 0, 'valid_from' => '2020-01-01']);
    $company = Customer::factory()->company()->create(['branch_id' => $branch->id]);
    discountAgreement($branch->id, $company->id, ['discount_includes_extras' => true]);
    $extra = Extra::query()->create(['branch_id' => $branch->id, 'code' => 'AER', 'name' => 'Taxa de aeroporto', 'charge_unit' => 'rental', 'currency' => 'AOA', 'amount' => kz(10000), 'tax_code' => 'ISENTO']);

    $q = quote($branch, ['category_id' => $category->id], '2027-03-01 10:00', '2027-03-05 10:00', ['customer_id' => $company->id, 'extras' => [$extra->id => 1]]);
    $discounts = array_values(array_filter($q['lines'], fn (array $l) => $l['type'] === 'discount'));

    expect(array_column($discounts, 'tax_code'))->toBe(['IVA', 'ISENTO'])
        ->and(array_column($discounts, 'amount'))->toBe([-kz(7200), -kz(1000)]);
});

test('agreement deposit in another currency is refused instead of mixing currencies', function () {
    [$branch, , $category] = pricingSetup();
    Currency::query()->forceCreate(['code' => 'USD', 'name' => 'Dólar', 'symbol' => 'US$', 'decimals' => 2, 'is_active' => true]);
    $company = Customer::factory()->company()->create(['branch_id' => $branch->id]);
    discountAgreement($branch->id, $company->id, ['currency' => 'USD', 'deposit_amount' => 50000]);

    expect(fn () => quote($branch, ['category_id' => $category->id], '2027-03-01 10:00', '2027-03-05 10:00', ['customer_id' => $company->id]))
        ->toThrow(ValidationException::class, 'está em USD e o tarifário em AOA');
});

test('quote duration is limited and the snapshot keeps band values', function () {
    [$branch, , $category] = pricingSetup();
    $target = ['category_id' => $category->id];

    expect(fn () => quote($branch, $target, '2027-03-01 10:00', '2030-12-01 10:00'))
        ->toThrow(ValidationException::class, 'duração máxima');

    $q = quote($branch, $target, '2027-03-01 10:00', '2027-03-05 10:00');
    expect($q['price_item']['band'])->toBe(['unit' => 'day', 'from_hours' => 72, 'to_hours' => 168, 'amount' => kz(18000)])
        ->and($q['price_item']['version'])->not->toBeNull()
        ->and(QuotePrice::MAX_DAYS)->toBe(1100);
});

test('quote endpoint rejects pickup dates far in the past or future', function () {
    [$branch, , $category] = pricingSetup();
    $agent = userWithRole(Role::CounterAgent, [$branch]);
    $payload = fn (string $pickup, string $return) => ['branch_id' => $branch->id, 'category_id' => $category->id, 'pickup_at' => $pickup, 'return_at' => $return];

    $this->actingAs($agent)->postJson(route('pricing.quote.store'), $payload('0001-01-01T00:00', '9999-12-31T00:00'))
        ->assertUnprocessable()->assertJsonValidationErrors('pickup_at');
    $this->actingAs($agent)->postJson(route('pricing.quote.store'), $payload('2040-01-01T10:00', '2040-01-03T10:00'))
        ->assertUnprocessable()->assertJsonValidationErrors('pickup_at');
});

test('amount multiplication refuses overflow', function () {
    expect(Amount::mul(Amount::MAX, 1100, 99))->toBe(Amount::MAX * 1100 * 99)
        ->and(fn () => Amount::mul(Amount::MAX, Amount::MAX))->toThrow(OverflowException::class);
});

// ADR 006: uma taxa nova entra em vigor numa nova data; a existente não muda retroactivamente.
test('tax rate code, rate and start are immutable after creation', function () {
    $rate = taxIva();

    $this->actingAs(admin())->put(route('pricing.tax-rates.update', $rate), ['code' => 'IVA2', 'name' => 'IVA', 'rate' => '16', 'valid_from' => '2021-01-01'])
        ->assertSessionHasErrors(['code', 'rate_bp', 'valid_from']);
    $this->actingAs(admin())->put(route('pricing.tax-rates.update', $rate), ['name' => 'IVA geral', 'valid_to' => '2027-12-31'])
        ->assertSessionHasNoErrors();

    $rate->refresh();
    expect($rate->code)->toBe('IVA')->and($rate->rate_bp)->toBe(1400)->and($rate->valid_from->toDateString())->toBe('2020-01-01')
        ->and($rate->name)->toBe('IVA geral')->and($rate->valid_to?->toDateString())->toBe('2027-12-31');
});

test('agreement rate plan must be in the agreement currency', function () {
    [$branch, $plan] = pricingSetup();
    Currency::query()->forceCreate(['code' => 'USD', 'name' => 'Dólar', 'symbol' => 'US$', 'decimals' => 2, 'is_active' => true]);
    $manager = userWithRole(Role::BranchManager, [$branch]);
    $company = Customer::factory()->company()->create(['branch_id' => $branch->id]);
    $payload = ['branch_id' => $branch->id, 'customer_id' => $company->id, 'code' => 'EMP-9', 'valid_from' => '2027-01-01', 'mode' => 'rate_plan', 'rate_plan_id' => $plan->id];

    $this->actingAs($manager)->post(route('pricing.agreements.store'), [...$payload, 'currency' => 'USD'])->assertSessionHasErrors('rate_plan_id');
    $this->actingAs($manager)->post(route('pricing.agreements.store'), [...$payload, 'currency' => 'AOA', 'deposit_amount' => '1 000,50'])->assertSessionHasNoErrors();
    expect(CorporateAgreement::query()->sole())->currency->toBe('AOA')->deposit_amount->toBe(100050);

    $this->actingAs($manager)->get(route('pricing.agreements.index', ['branch' => $branch->id, 'search' => 'EMP-9']))->assertOk()
        ->assertInertia(fn ($page) => $page->has('agreements.data', 1)->has('agreements.links'));
});

test('branch grace setting uses a form request and stays within the branch', function () {
    [$branch] = pricingSetup();
    $other = pricingSetup()[0];
    $manager = userWithRole(Role::BranchManager, [$branch]);

    $this->actingAs($manager)->put(route('pricing.settings.update'), ['branch_id' => $branch->id, 'grace_minutes' => 30])->assertSessionHasNoErrors();
    $this->actingAs($manager)->put(route('pricing.settings.update'), ['branch_id' => $branch->id, 'grace_minutes' => 9999])->assertSessionHasErrors('grace_minutes');
    $this->actingAs($manager)->put(route('pricing.settings.update'), ['branch_id' => $other->id, 'grace_minutes' => 10])->assertForbidden();

    expect(BranchPricingSettings::query()->withoutGlobalScopes()->find($branch->id)?->grace_minutes)->toBe(30)
        ->and(BranchPricingSettings::query()->withoutGlobalScopes()->find($other->id)?->grace_minutes)->not->toBe(10);
});

test('a database check rejects an inconsistent agreement mode', function () {
    [$branch, $plan] = pricingSetup();
    $company = Customer::factory()->company()->create(['branch_id' => $branch->id]);

    expect(fn () => CorporateAgreement::query()->create([
        'branch_id' => $branch->id, 'customer_id' => $company->id, 'code' => 'X', 'valid_from' => '2027-01-01',
        'mode' => 'discount', 'discount_bp' => 1000, 'rate_plan_id' => $plan->id,
    ]))->toThrow(QueryException::class);

    // Item de preço tem de ser da mesma delegação do tarifário (FK composta).
    $other = pricingSetup()[0];
    expect(fn () => RatePlan::query()->find($plan->id)?->items()->create(['branch_id' => $other->id, 'target_type' => 'category', 'target_id' => 1]))
        ->toThrow(QueryException::class);
});

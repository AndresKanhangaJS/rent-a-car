<?php

use App\Modules\Audit\Domain\Models\AuditEntry;
use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Pricing\Domain\Models\CorporateAgreement;
use App\Modules\Pricing\Domain\Models\Currency;
use App\Modules\Pricing\Domain\Models\RatePlan;
use App\Modules\Pricing\Domain\Models\Season;
use App\Modules\Shared\Domain\Models\Import;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function planPayload(Branch $branch, array $overrides = []): array
{
    return ['branch_id' => $branch->id, 'code' => 'base-2027', 'name' => 'Base 2027', 'currency' => 'aoa', 'prices_include_tax' => '1', 'tax_code' => 'iva', 'valid_from' => '2027-01-01', 'is_active' => '1', ...$overrides];
}

function itemPayload(int $categoryId, array $overrides = []): array
{
    return [
        'target_type' => 'category', 'target_id' => $categoryId, 'km_included_per_day' => '200', 'extra_km_amount' => '150,00', 'deposit_amount' => '150 000,00',
        'bands' => [
            ['unit' => 'hour', 'from_hours' => 0, 'to_hours' => 24, 'amount' => '3 000,00'],
            ['unit' => 'day', 'from_hours' => 24, 'to_hours' => '', 'amount' => '20 000,00'],
        ],
        ...$overrides,
    ];
}

// T-09 / CA-01 / CA-11
test('branch manager manages prices only in own branch; counter agent only views and quotes', function () {
    taxIva();
    [$a, $b] = Branch::factory()->count(2)->create();
    $manager = userWithRole(Role::BranchManager, [$a]);
    $agent = userWithRole(Role::CounterAgent, [$a]);

    $this->actingAs($manager)->post(route('pricing.rate-plans.store'), planPayload($a))->assertSessionHasNoErrors();
    $plan = RatePlan::query()->sole();
    expect($plan->code)->toBe('BASE-2027')->and($plan->currency)->toBe('AOA');

    $this->actingAs($manager)->post(route('pricing.rate-plans.store'), planPayload($b, ['code' => 'X']))->assertSessionHasErrors('branch_id');
    $foreign = RatePlan::factory()->create(['branch_id' => $b->id]);
    $this->actingAs($manager)->get(route('pricing.rate-plans.show', $foreign))->assertNotFound();

    $this->actingAs($agent)->get(route('pricing.rate-plans.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('plans.data', 1)->where('can.manage', false));
    $this->actingAs($agent)->post(route('pricing.rate-plans.store'), planPayload($a, ['code' => 'Y']))->assertForbidden();
    $this->actingAs($agent)->post(route('pricing.rate-plans.items.store', $plan), itemPayload(1))->assertForbidden();
    $this->actingAs($agent)->post(route('pricing.tax-rates.store'), [])->assertForbidden();
    $this->actingAs(userWithRole(Role::FleetTechnician, [$a]))->get(route('pricing.rate-plans.index'))->assertForbidden();
    $this->actingAs($manager)->post(route('pricing.currencies.store'), ['code' => 'USD'])->assertForbidden();
});

// RF-02 / T-10 / RN-04
test('items are saved with money parsed and bands validated', function () {
    taxIva();
    $branch = Branch::factory()->create();
    $category = VehicleCategory::factory()->create();
    $plan = RatePlan::factory()->create(['branch_id' => $branch->id]);

    $this->actingAs(admin())->post(route('pricing.rate-plans.items.store', $plan), itemPayload($category->id))->assertSessionHasNoErrors();
    $item = $plan->items()->sole();
    expect($item->deposit_amount)->toBe(kz(150000))
        ->and($item->bands->pluck('amount')->all())->toBe([kz(3000), kz(20000)])
        ->and(AuditEntry::query()->where('event', 'bands-updated')->exists())->toBeTrue();

    $bad = fn (array $bands) => $this->actingAs(admin())->put(route('pricing.rate-plans.items.update', [$plan, $item]), itemPayload($category->id, ['bands' => $bands]));
    $bad([['unit' => 'day', 'from_hours' => 24, 'to_hours' => '', 'amount' => '1']])->assertSessionHasErrors(['bands' => 'O primeiro escalão tem de começar em 0 horas.']);
    $bad([['unit' => 'day', 'from_hours' => 0, 'to_hours' => 48, 'amount' => '1'], ['unit' => 'day', 'from_hours' => 72, 'to_hours' => '', 'amount' => '1']])->assertSessionHasErrors('bands');
    $bad([['unit' => 'day', 'from_hours' => 0, 'to_hours' => '', 'amount' => '1'], ['unit' => 'day', 'from_hours' => 0, 'to_hours' => 10, 'amount' => '1']])->assertSessionHasErrors('bands');
    $bad([['unit' => 'day', 'from_hours' => 0, 'to_hours' => '', 'amount' => 'abc']])->assertSessionHasErrors('bands.0.amount');

    // Alvo inexistente e viatura de outra delegação.
    $this->actingAs(admin())->post(route('pricing.rate-plans.items.store', $plan), itemPayload(999999))->assertSessionHasErrors('target_id');
    $other = vehicleIn(Branch::factory()->create());
    $this->actingAs(admin())->post(route('pricing.rate-plans.items.store', $plan), itemPayload($other->id, ['target_type' => 'vehicle']))
        ->assertSessionHasErrors(['target_id' => 'A viatura não existe nesta delegação.']);

    $this->actingAs(admin())->delete(route('pricing.rate-plans.items.destroy', [$plan, $item]))->assertSessionHasNoErrors();
    expect($plan->items()->count())->toBe(0);
});

// T-14 / CA-13 / RN-05 / P11
test('only one active price per target: activating a second plan is refused', function () {
    taxIva();
    $branch = Branch::factory()->create();
    $category = VehicleCategory::factory()->create();
    $first = RatePlan::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
    priceItem($first, 'category', $category->id, [['day', 0, null, 20000]]);

    $this->actingAs(admin())->post(route('pricing.rate-plans.store'), planPayload($branch, ['code' => 'NOVO', 'is_active' => '0']))->assertSessionHasNoErrors();
    $second = RatePlan::query()->where('code', 'NOVO')->sole();
    $this->actingAs(admin())->post(route('pricing.rate-plans.items.store', $second), itemPayload($category->id))->assertSessionHasNoErrors();

    $update = fn (array $o = []) => $this->actingAs(admin())->put(route('pricing.rate-plans.update', $second), [...collect(planPayload($branch))->except(['branch_id', 'code', 'currency'])->all(), ...$o]);
    $update(['is_active' => '1'])->assertSessionHasErrors(['is_active' => "Já existe um preço activo para esta viatura/modelo/categoria nesta época (tarifário {$first->code}). Desactive-o primeiro."]);
    expect($second->fresh()->is_active)->toBeFalse();

    // Vigências que não se sobrepõem são aceites (ex.: tarifário do ano seguinte).
    $first->update(['valid_to' => '2026-12-31']);
    $update(['is_active' => '1', 'valid_from' => '2027-01-01'])->assertSessionHasNoErrors();
    expect($second->fresh()->is_active)->toBeTrue();

    // Adicionar a um tarifário activo um alvo que já tem preço activo noutro também é recusado.
    $first->update(['valid_to' => null]);
    $third = RatePlan::factory()->create(['branch_id' => $branch->id, 'is_active' => false]);
    priceItem($third, 'category', $category->id, [['day', 0, null, 1]]);
    $this->actingAs(admin())->put(route('pricing.rate-plans.update', $third), [...collect(planPayload($branch))->except(['branch_id', 'code', 'currency'])->all(), 'is_active' => '1'])
        ->assertSessionHasErrors('is_active');
});

// T-08 / CA-10
test('copy to another branch is inactive and independent; vehicle prices are skipped', function () {
    taxIva();
    [$a, $b] = Branch::factory()->count(2)->create();
    $category = VehicleCategory::factory()->create();
    $plan = RatePlan::factory()->create(['branch_id' => $a->id]);
    $catItem = priceItem($plan, 'category', $category->id, standardBands(), ['deposit_amount' => kz(1000)]);
    priceItem($plan, 'vehicle', vehicleIn($a)->id, [['day', 0, null, 1]]);

    $this->actingAs(admin())->post(route('pricing.rate-plans.copy', $plan), ['branch_id' => $b->id, 'code' => 'base-b', 'name' => 'Base B'])->assertSessionHasNoErrors();

    $copy = RatePlan::query()->where('branch_id', $b->id)->sole();
    $copied = $copy->items()->with('bands')->sole();
    expect($copy->is_active)->toBeFalse()->and($copy->code)->toBe('BASE-B')
        ->and($copied->bands)->toHaveCount(4)->and($copied->deposit_amount)->toBe(kz(1000));

    $catItem->bands()->update(['amount' => 1]);
    expect($copied->fresh()->bands->pluck('amount')->all())->toBe(array_map(fn ($b) => kz($b[3]), standardBands()));

    $this->actingAs(userWithRole(Role::BranchManager, [$a]))
        ->post(route('pricing.rate-plans.copy', $plan), ['branch_id' => $b->id, 'code' => 'X', 'name' => 'X'])->assertForbidden();
});

test('seasons, extras, agreements, taxes and currencies are managed with validation', function () {
    taxIva();
    $branch = Branch::factory()->create();
    $manager = userWithRole(Role::BranchManager, [$branch]);

    $this->actingAs($manager)->post(route('pricing.seasons.store'), ['branch_id' => $branch->id, 'name' => 'Natal', 'starts_on' => '2026-12-20', 'ends_on' => '2027-01-05', 'recurs_yearly' => '1', 'mode' => 'percent', 'adjustment' => '20'])
        ->assertSessionHasNoErrors();
    expect(Season::query()->sole()->adjustment_bp)->toBe(2000);
    $this->actingAs($manager)->post(route('pricing.seasons.store'), ['branch_id' => $branch->id, 'name' => 'X', 'starts_on' => '2027-02-10', 'ends_on' => '2027-02-01', 'mode' => 'percent', 'adjustment' => ''])
        ->assertSessionHasErrors(['ends_on', 'adjustment_bp']);

    $this->actingAs($manager)->post(route('pricing.extras.store'), ['branch_id' => $branch->id, 'code' => 'gps', 'name' => 'GPS', 'charge_unit' => 'day', 'currency' => 'AOA', 'amount' => '1 500,00', 'max_amount' => '10000'])
        ->assertSessionHasNoErrors();
    $this->actingAs($manager)->post(route('pricing.extras.store'), ['branch_id' => $branch->id, 'code' => 'gps', 'name' => 'GPS 2', 'charge_unit' => 'day', 'currency' => 'AOA', 'amount' => '1'])
        ->assertSessionHasErrors('code');

    // RN-10: só empresas activas da mesma delegação.
    $company = Customer::factory()->company()->create(['branch_id' => $branch->id]);
    $person = Customer::factory()->create(['branch_id' => $branch->id]);
    $agreement = fn (int $customer) => ['branch_id' => $branch->id, 'customer_id' => $customer, 'code' => 'emp-1', 'valid_from' => '2027-01-01', 'mode' => 'discount', 'discount' => '10', 'currency' => 'AOA'];
    $this->actingAs($manager)->post(route('pricing.agreements.store'), $agreement($person->id))->assertSessionHasErrors('customer_id');
    $this->actingAs($manager)->post(route('pricing.agreements.store'), $agreement($company->id))->assertSessionHasNoErrors();
    expect(CorporateAgreement::query()->sole()->discount_bp)->toBe(1000);
    $this->actingAs($manager)->getJson(route('pricing.agreements.companies', ['branch' => $branch->id, 'q' => mb_substr($company->name, 0, 4)]))
        ->assertOk()->assertJsonPath('data.0.id', $company->id);

    // Sede: taxas e moedas.
    $this->actingAs(admin())->post(route('pricing.tax-rates.store'), ['code' => 'iva', 'name' => 'IVA', 'rate' => '16', 'valid_from' => '2028-01-01'])->assertSessionHasNoErrors();
    $this->actingAs(admin())->post(route('pricing.tax-rates.store'), ['code' => 'iva', 'name' => 'IVA', 'rate' => '16', 'valid_from' => '2028-01-01'])->assertSessionHasErrors('valid_from');
    $this->actingAs(admin())->post(route('pricing.currencies.store'), ['code' => 'usd', 'name' => 'Dólar', 'symbol' => 'US$', 'decimals' => 2])->assertSessionHasNoErrors();
    $this->actingAs(admin())->put(route('pricing.currencies.update', 'AOA'), ['name' => 'Kwanza', 'symbol' => 'Kz', 'is_active' => '0'])
        ->assertSessionHasErrors(['is_active' => 'A moeda padrão não pode ser desactivada.']);
    expect(Currency::query()->find('AOA')->is_active)->toBeTrue()
        ->and(AuditEntry::query()->where('event', 'currency-created')->exists())->toBeTrue();
});

test('quote endpoint returns JSON and validates the branch', function () {
    [$branch, , $category] = pricingSetup();
    $agent = userWithRole(Role::CounterAgent, [$branch]);

    $this->actingAs($agent)->postJson(route('pricing.quote.store'), [
        'branch_id' => $branch->id, 'category_id' => $category->id, 'pickup_at' => '2027-03-01T10:00', 'return_at' => '2027-03-05T10:00',
    ])->assertOk()->assertJsonPath('total', kz(72000))->assertJsonPath('pickup_at', '2027-03-01T09:00:00+00:00');

    $this->actingAs($agent)->postJson(route('pricing.quote.store'), [
        'branch_id' => Branch::factory()->create()->id, 'category_id' => $category->id, 'pickup_at' => '2027-03-01T10:00', 'return_at' => '2027-03-05T10:00',
    ])->assertUnprocessable()->assertJsonValidationErrors('branch_id');

    $this->actingAs($agent)->get(route('pricing.quote.show'))->assertOk();
});

// T-12 / RN-14
test('price import is all-or-nothing and follows the form rules', function () {
    Storage::fake('local');
    taxIva();
    $branch = Branch::factory()->create(['code' => 'LDA-01']);
    $category = VehicleCategory::factory()->create(['code' => 'SUV']);
    $plan = RatePlan::factory()->create(['branch_id' => $branch->id, 'code' => 'BASE']);

    $csv = function (array $rows) {
        $headers = ['branch', 'rate_plan', 'target_type', 'target', 'season', 'km_included_per_day', 'extra_km_amount', 'deposit_amount', 'unit', 'from_hours', 'to_hours', 'amount'];

        return UploadedFile::fake()->createWithContent('precos.csv', implode("\n", [implode(',', $headers), ...array_map(fn ($r) => implode(',', $r), $rows)])."\n");
    };

    $this->actingAs(admin())->post(route('imports.store'), ['type' => 'pricing.rate-plan-items', 'file' => $csv([
        ['lda-01', 'base', 'Categoria', 'suv', '', '200', '150', '150000', 'Hora', '0', '24', '3000'],
        ['lda-01', 'base', 'Categoria', 'suv', '', '', '', '', 'Dia', '24', '', '20000'],
    ])])->assertRedirect();
    expect(Import::query()->latest('id')->first()->status)->toBe('completed')
        ->and($plan->items()->sole()->bands()->count())->toBe(2);

    $this->actingAs(admin())->post(route('imports.store'), ['type' => 'pricing.rate-plan-items', 'file' => $csv([
        ['lda-01', 'base', 'Categoria', 'suv', '', '', '', '', 'Dia', '0', '48', '1'],
        ['lda-01', 'base', 'Categoria', 'suv', '', '', '', '', 'Dia', '72', '', '1'],
        ['lda-01', 'base', 'Categoria', 'XPTO', '', '', '', '', 'Dia', '0', '', '1'],
    ])])->assertRedirect();
    $errors = collect(Import::query()->latest('id')->first()->errors);
    expect(Import::query()->latest('id')->first()->status)->toBe('failed')
        ->and($errors->firstWhere('line', 3)['message'])->toBe('Esperado início em 48 h (escalões contíguos e por ordem).')
        ->and($errors->firstWhere('line', 4)['message'])->toContain('Alvo inexistente')
        ->and($plan->items()->sole()->bands()->count())->toBe(2);
});

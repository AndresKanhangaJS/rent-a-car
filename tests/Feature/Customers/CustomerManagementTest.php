<?php

use App\Modules\Audit\Domain\Models\AuditEntry;
use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use Inertia\Testing\AssertableInertia as Assert;

// T-01 / CA-01
test('counter agent registers an individual; it is active, audited and searchable', function () {
    $branch = Branch::factory()->create();
    $agent = userWithRole(Role::CounterAgent, [$branch]);

    $this->actingAs($agent)->post(route('customers.store'), individualPayload($branch, [
        'licence_number' => 'ld-1234567', 'licence_country' => 'AO',
        'licence_issued_on' => '2015-01-10', 'licence_expires_on' => now()->addYears(3)->toDateString(),
    ]))->assertSessionHasNoErrors();

    $customer = Customer::query()->sole();
    expect($customer->status->value)->toBe('active')
        ->and($customer->individual->id_document_number_normalized)->toBe('004567890LA042')
        ->and($customer->phone_normalized)->toBe('244923111222')
        ->and($customer->marketing_consent_at)->not->toBeNull()
        ->and(AuditEntry::query()->where('subject_id', $customer->id)->where('event', 'created')->where('causer_id', $agent->id)->exists())->toBeTrue();

    // RN-03: condutor principal
    $driver = $customer->drivers()->sole();
    expect($driver->is_primary)->toBeTrue()->and($driver->full_name)->toBe('Cliente Teste');

    // T-07: pesquisa por nome (início de palavra), documento, telefone e email
    foreach (['Teste', '004567890', '923 111', 'cliente@'] as $term) {
        $this->actingAs($agent)
            ->get(route('customers.index', ['search' => $term]))
            ->assertInertia(fn (Assert $page) => $page->has('customers.data', 1));
    }
});

test('company registration requires NIF, email and contact', function () {
    $branch = Branch::factory()->create();

    $this->actingAs(admin())
        ->post(route('customers.store'), companyPayload($branch, ['nif' => '', 'email' => '', 'contact_name' => '']))
        ->assertSessionHasErrors(['nif', 'email', 'contact_name']);

    $this->actingAs(admin())->post(route('customers.store'), companyPayload($branch))->assertSessionHasNoErrors();

    $customer = Customer::query()->sole();
    expect($customer->nif_normalized)->toBe('5417000001')
        ->and($customer->company->contact_name)->toBe('Contacto Teste');

    $this->actingAs(admin())
        ->get(route('customers.index', ['branch' => '', 'search' => '5417000']))
        ->assertInertia(fn (Assert $page) => $page->has('customers.data', 1));
});

// T-02 / CA-02 / CA-03
test('duplicate NIF in the same branch is rejected', function () {
    $branch = Branch::factory()->create();
    $this->actingAs(admin())->post(route('customers.store'), companyPayload($branch));

    $this->actingAs(admin())
        ->post(route('customers.store'), companyPayload($branch, ['nif' => '5417-000-001', 'name' => 'Outra']))
        ->assertSessionHasErrors(['nif' => 'Já existe um cliente com este NIF.']);

    expect(Customer::query()->count())->toBe(1);
});

test('duplicate document in the same branch is rejected', function () {
    $branch = Branch::factory()->create();
    $this->actingAs(admin())->post(route('customers.store'), individualPayload($branch));

    $this->actingAs(admin())
        ->post(route('customers.store'), individualPayload($branch, ['id_document_number' => ' 004567890 LA 042 ']))
        ->assertSessionHasErrors(['id_document_number' => 'Já existe um cliente com este documento.']);
});

// T-14 / D1a / D3a / CA-13
test('the same person can be registered in another branch; a block elsewhere shows a warning', function () {
    [$a, $b] = Branch::factory()->count(2)->create();
    $this->actingAs(admin())->post(route('customers.store'), individualPayload($a));
    $first = Customer::query()->sole();
    $this->actingAs(admin())->patch(route('customers.block', $first), ['reason_id' => blockReason('Danos não pagos')->id])->assertSessionHasNoErrors();

    $this->actingAs(userWithRole(Role::CounterAgent, [$b]))
        ->post(route('customers.store'), individualPayload($b))
        ->assertSessionHasNoErrors();

    $second = Customer::query()->where('branch_id', $b->id)->sole();
    $this->actingAs(userWithRole(Role::CounterAgent, [$b]))
        ->get(route('customers.show', $second))
        ->assertInertia(fn (Assert $page) => $page
            ->where('eligibility.eligible', true)
            ->where('eligibility.warnings.0', 'Bloqueado noutra delegação: Danos não pagos.'));
});

// T-10 / RN-01
test('type and branch cannot be changed on edit', function () {
    $branch = Branch::factory()->create();
    $customer = customerIn($branch);
    $payload = individualPayload($branch, ['id_document_number' => $customer->individual->id_document_number]);

    $this->actingAs(admin())->put(route('customers.update', $customer), [...$payload, 'type' => 'company'])
        ->assertSessionHasErrors(['type', 'branch_id']);

    unset($payload['type'], $payload['branch_id']);
    $this->actingAs(admin())->put(route('customers.update', $customer), [...$payload, 'name' => 'Nome Novo', 'marketing_consent' => '1'])
        ->assertSessionHasNoErrors();

    expect($customer->fresh()->name)->toBe('Nome Novo')
        ->and($customer->fresh()->marketing_consent)->toBeTrue();
});

// §9: Financeiro só dados fiscais
test('finance edits only fiscal data', function () {
    $branch = Branch::factory()->create();
    $customer = customerIn($branch);
    $finance = userWithRole(Role::Finance);

    $this->actingAs($finance)->put(route('customers.update', $customer), [])->assertForbidden();
    $this->actingAs($finance)
        ->put(route('customers.fiscal', $customer), ['name' => 'Nome Fiscal', 'nif' => '123456789', 'address' => 'Nova morada', 'country' => 'AO', 'phone' => '1'])
        ->assertSessionHasNoErrors();

    $customer->refresh();
    expect($customer->name)->toBe('Nome Fiscal')->and($customer->nif_normalized)->toBe('123456789')->and($customer->phone)->not->toBe('1');
});

// T-03 / CA-10
test('endpoints are forbidden without permission', function () {
    $branch = Branch::factory()->create();
    $customer = customerIn($branch);
    $tech = userWithRole(Role::FleetTechnician, [$branch]);
    $agent = userWithRole(Role::CounterAgent, [$branch]);
    $auditor = userWithRole(Role::Auditor);

    $this->actingAs($tech)->get(route('customers.index'))->assertForbidden();
    $this->actingAs($tech)->get(route('customers.lookup', ['q' => 'ab']))->assertForbidden();
    $this->actingAs($agent)->patch(route('customers.block', $customer), ['reason_id' => blockReason()->id])->assertForbidden();
    $this->actingAs($agent)->get(route('customers.block-reasons.index'))->assertForbidden();
    $this->actingAs($auditor)->get(route('customers.show', $customer))->assertOk();
    $this->actingAs($auditor)->post(route('customers.store'), individualPayload($branch))->assertForbidden();
    $this->actingAs($auditor)->put(route('customers.fiscal', $customer), [])->assertForbidden();
    $this->actingAs($auditor)->post(route('customers.drivers.store', $customer), [])->assertForbidden();
});

// T-12 / CA-12
test('customers are isolated by branch', function () {
    [$a, $b] = Branch::factory()->count(2)->create();
    $agent = userWithRole(Role::CounterAgent, [$a]);
    customerIn($a);
    $foreign = customerIn($b);

    $this->actingAs($agent)
        ->get(route('customers.index', ['branch' => '']))
        ->assertInertia(fn (Assert $page) => $page->has('customers.data', 1));

    $this->actingAs($agent)->get(route('customers.show', $foreign))->assertNotFound();
    $this->actingAs($agent)->put(route('customers.update', $foreign), [])->assertNotFound();
    $this->actingAs($agent)->post(route('customers.store'), individualPayload($b))->assertSessionHasErrors('branch_id');

    $manager = userWithRole(Role::BranchManager, [$a]);
    $this->actingAs($manager)->patch(route('customers.block', $foreign), ['reason_id' => blockReason()->id])->assertNotFound();
});

// T-09 / CA-09
test('listing many customers is paginated without lazy loading', function () {
    $branch = Branch::factory()->create();
    Customer::factory()->count(60)->create(['branch_id' => $branch->id]);
    Customer::factory()->company()->count(5)->create(['branch_id' => $branch->id]);

    $this->actingAs(admin())
        ->get(route('customers.index', ['branch' => '', 'per_page' => 25, 'type' => 'company']))
        ->assertInertia(fn (Assert $page) => $page->component('customers/index')->has('customers.data', 5));

    $this->actingAs(admin())
        ->get(route('customers.index', ['branch' => '', 'per_page' => 25]))
        ->assertInertia(fn (Assert $page) => $page->has('customers.data', 25)->where('customers.meta.total', 65));
});

test('viewing a customer is audited and lookup returns JSON', function () {
    $branch = Branch::factory()->create();
    $customer = customerIn($branch, ['name' => 'Maria Exemplo']);
    $agent = userWithRole(Role::CounterAgent, [$branch]);

    $this->actingAs($agent)->get(route('customers.show', $customer))->assertOk();
    expect(AuditEntry::query()->where('event', 'viewed')->where('subject_id', $customer->id)->where('causer_id', $agent->id)->exists())->toBeTrue();

    $this->actingAs($agent)->getJson(route('customers.lookup', ['q' => 'Exem']))
        ->assertOk()->assertJsonPath('data.0.id', $customer->id);
});

// CA-06
test('expired or expiring documents are flagged', function () {
    $branch = Branch::factory()->create();
    $expired = customerIn($branch);
    $expired->individual->update(['id_document_expires_on' => now()->subDay()->toDateString()]);
    $expiring = customerIn($branch);
    $expiring->individual->update(['id_document_expires_on' => now()->addDays(10)->toDateString()]);

    $this->actingAs(admin())
        ->get(route('customers.index', ['branch' => '', 'sort' => 'created_at']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('customers.data.0.individual.id_document_expiry', 'expired')
            ->where('customers.data.1.individual.id_document_expiry', 'expiring'));
});

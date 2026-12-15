<?php

use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Customers\Domain\Models\CustomerBlockReason;
use App\Modules\Customers\Domain\Models\Driver;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;

function driverPayload(array $overrides = []): array
{
    return [
        'full_name' => 'Condutor Teste',
        'birth_date' => now()->subYears(30)->toDateString(),
        'licence_number' => 'LD-7654321',
        'licence_country' => 'AO',
        'licence_issued_on' => now()->subYears(5)->toDateString(),
        'licence_expires_on' => now()->addYears(5)->toDateString(),
        'is_primary' => '0',
        'is_active' => '1',
        ...$overrides,
    ];
}

// T-04 / CA-04
test('company has several drivers; only one primary', function () {
    $branch = Branch::factory()->create();
    $company = Customer::factory()->company()->create(['branch_id' => $branch->id]);
    $agent = userWithRole(Role::CounterAgent, [$branch]);

    $this->actingAs($agent)->post(route('customers.drivers.store', $company), driverPayload(['is_primary' => '1']))->assertSessionHasNoErrors();
    $this->actingAs($agent)->post(route('customers.drivers.store', $company), driverPayload(['licence_number' => 'LD-0000001', 'is_primary' => '1']))->assertSessionHasNoErrors();
    $this->actingAs($agent)->post(route('customers.drivers.store', $company), driverPayload(['licence_number' => 'LD-0000002', 'is_active' => '0']))->assertSessionHasNoErrors();

    expect($company->drivers()->count())->toBe(3)
        ->and($company->drivers()->where('is_primary', true)->value('licence_number'))->toBe('LD-0000001')
        ->and($company->drivers()->where('is_active', false)->count())->toBe(1);

    // mesma carta no mesmo cliente
    $this->actingAs($agent)->post(route('customers.drivers.store', $company), driverPayload())->assertSessionHasErrors('licence_number');

    $driver = $company->drivers()->where('licence_number', 'LD-0000002')->sole();
    $this->actingAs($agent)->put(route('customers.drivers.update', [$company, $driver]), driverPayload(['licence_number' => 'LD-0000002', 'full_name' => 'Outro Nome']))
        ->assertSessionHasNoErrors();
    expect($driver->fresh()->full_name)->toBe('Outro Nome');
});

// T-11 / CA-11 / RN-10
test('drivers must be at least 18', function () {
    $branch = Branch::factory()->create();
    $customer = customerIn($branch);

    $this->actingAs(admin())
        ->post(route('customers.drivers.store', $customer), driverPayload(['birth_date' => now()->subYears(17)->toDateString()]))
        ->assertSessionHasErrors(['birth_date' => 'O condutor tem de ter pelo menos 18 anos.']);

    $this->actingAs(admin())
        ->post(route('customers.drivers.store', $customer), driverPayload(['birth_date' => now('Africa/Luanda')->subYears(18)->toDateString()]))
        ->assertSessionHasNoErrors();

    // Particular menor com carta na criação também é recusado.
    $this->actingAs(admin())->post(route('customers.store'), individualPayload($branch, [
        'id_document_number' => '999999999LA999', 'birth_date' => now()->subYears(17)->toDateString(),
        'licence_number' => 'X-1234', 'licence_country' => 'AO', 'licence_issued_on' => now()->subMonth()->toDateString(),
        'licence_expires_on' => now()->addYear()->toDateString(),
    ]))->assertSessionHasErrors('birth_date');
});

test('a driver of another customer cannot be edited through this customer', function () {
    $branch = Branch::factory()->create();
    $customer = customerIn($branch);
    $other = Driver::factory()->create(['customer_id' => customerIn($branch)->id]);

    $this->actingAs(admin())->put(route('customers.drivers.update', [$customer, $other]), driverPayload())->assertNotFound();
});

// T-05 / CA-07 / RN-05 / RN-11
test('branch manager blocks and unblocks with a reason; history is kept', function () {
    $branch = Branch::factory()->create();
    $manager = userWithRole(Role::BranchManager, [$branch]);
    $customer = customerIn($branch);
    $reason = blockReason('Pagamentos em atraso');

    $this->actingAs($manager)->patch(route('customers.block', $customer), [])->assertSessionHasErrors('reason_id');
    $this->actingAs($manager)->patch(route('customers.block', $customer), ['reason_id' => $reason->id, 'notes' => 'Factura 12'])->assertSessionHasNoErrors();
    expect($customer->fresh()->status->value)->toBe('blocked');

    $this->actingAs($manager)->patch(route('customers.block', $customer), ['reason_id' => $reason->id])
        ->assertSessionHasErrors(['reason_id' => 'O cliente já está bloqueado.']);

    $this->actingAs($manager)->patch(route('customers.unblock', $customer), ['reason_id' => blockReason('Situação regularizada')->id])->assertSessionHasNoErrors();

    $history = $customer->blocks()->orderBy('id')->get();
    expect($customer->fresh()->status->value)->toBe('active')
        ->and($history->pluck('action')->all())->toBe(['block', 'unblock'])
        ->and($history[0]->user_id)->toBe($manager->id)
        ->and($history[0]->notes)->toBe('Factura 12');

    expect(fn () => $history[0]->update(['notes' => 'x']))->toThrow(LogicException::class);
});

// T-13
test('headquarters manages block reasons; inactive reasons are refused', function () {
    $this->actingAs(admin())->post(route('customers.block-reasons.store'), ['name' => 'Fraude documental'])->assertSessionHasNoErrors();
    $reason = CustomerBlockReason::query()->sole();

    $this->actingAs(admin())->post(route('customers.block-reasons.store'), ['name' => 'Fraude documental'])->assertSessionHasErrors('name');
    $this->actingAs(admin())->put(route('customers.block-reasons.update', $reason), ['name' => 'Fraude documental', 'is_active' => '0'])->assertSessionHasNoErrors();

    $customer = customerIn(Branch::factory()->create());
    $this->actingAs(admin())->patch(route('customers.block', $customer), ['reason_id' => $reason->id])->assertSessionHasErrors('reason_id');

    $manager = userWithRole(Role::BranchManager, [$customer->branch]);
    $this->actingAs($manager)->post(route('customers.block-reasons.store'), ['name' => 'X'])->assertForbidden();
});

test('deactivate and reactivate; blocked customers cannot be deactivated', function () {
    $branch = Branch::factory()->create();
    $customer = customerIn($branch);
    $agent = userWithRole(Role::CounterAgent, [$branch]);

    $this->actingAs($agent)->patch(route('customers.status', $customer), ['active' => '0'])->assertSessionHasNoErrors();
    expect($customer->fresh()->status->value)->toBe('inactive');
    $this->actingAs($agent)->patch(route('customers.status', $customer), ['active' => '1'])->assertSessionHasNoErrors();

    $this->actingAs(admin())->patch(route('customers.block', $customer), ['reason_id' => blockReason()->id]);
    $this->actingAs($agent)->patch(route('customers.status', $customer), ['active' => '0'])->assertSessionHasErrors('status');
});

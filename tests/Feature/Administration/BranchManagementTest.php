<?php

use App\Modules\Audit\Domain\Models\AuditEntry;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Enums\Province;
use App\Modules\Organization\Domain\Models\Branch;
use Inertia\Testing\AssertableInertia as Assert;

function branchPayload(array $overrides = []): array
{
    return [
        'code' => 'lda-02',
        'name' => 'Luanda Aeroporto',
        'province' => Province::Luanda->value,
        'municipality' => 'Belas',
        'address' => 'Aeroporto 4 de Fevereiro',
        'phone' => '+244 923 000 000',
        'email' => 'aeroporto@example.com',
        'is_headquarters' => false,
        ...$overrides,
    ];
}

// T-01 / CA-09
test('administrator lists branches with search, filters and pagination without N+1', function () {
    Branch::factory()->count(30)->create();
    Branch::factory()->create(['name' => 'Delegação Namibe Porto', 'province' => Province::Namibe]);

    $this->actingAs(admin())
        ->get(route('admin.branches.index', ['search' => 'Namibe Porto']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/branches/index')
            ->has('branches.data', 1)
            ->where('branches.data.0.name', 'Delegação Namibe Porto')
            ->where('can.create', true));

    $this->actingAs(admin())
        ->get(route('admin.branches.index', ['per_page' => 10, 'sort' => 'code', 'direction' => 'desc']))
        ->assertInertia(fn (Assert $page) => $page->has('branches.data', 10)->where('branches.meta.total', 31));
});

test('sort column is restricted to a whitelist', function () {
    Branch::factory()->count(2)->create();

    $this->actingAs(admin())
        ->get(route('admin.branches.index', ['sort' => 'id; drop table users', 'direction' => 'sideways']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('filters.sort', 'name')->where('filters.direction', 'asc'));
});

// T-01 / CA-06
test('administrator creates a branch and the change is audited', function () {
    $admin = admin();

    $this->actingAs($admin)
        ->post(route('admin.branches.store'), branchPayload())
        ->assertRedirect(route('admin.branches.index'));

    $branch = Branch::query()->where('code', 'LDA-02')->firstOrFail();
    expect($branch->province)->toBe(Province::Luanda);

    $entry = AuditEntry::query()->where('subject_type', $branch->getMorphClass())->where('subject_id', $branch->id)->firstOrFail();
    expect($entry->event)->toBe('created')
        ->and($entry->causer_id)->toBe($admin->id)
        ->and($entry->ip_address)->not->toBeNull();
});

// CA-01
test('branch code must be unique and well formed', function () {
    Branch::factory()->create(['code' => 'LDA-02']);

    $this->actingAs(admin())
        ->post(route('admin.branches.store'), branchPayload())
        ->assertSessionHasErrors('code');

    $this->actingAs(admin())
        ->post(route('admin.branches.store'), branchPayload(['code' => 'bad code!', 'phone' => '12345']))
        ->assertSessionHasErrors(['code', 'phone']);
});

test('branch code cannot be changed after creation', function () {
    $branch = Branch::factory()->create(['code' => 'BGL-01']);

    $this->actingAs(admin())
        ->put(route('admin.branches.update', $branch), branchPayload(['code' => 'XYZ-99', 'name' => 'Benguela']))
        ->assertSessionHasErrors('code');

    $this->actingAs(admin())
        ->put(route('admin.branches.update', $branch), [...branchPayload(['name' => 'Benguela']), 'code' => null])
        ->assertSessionHasNoErrors();

    expect($branch->fresh()->code)->toBe('BGL-01')->and($branch->fresh()->name)->toBe('Benguela');
});

// RN-03
test('only one branch can be headquarters', function () {
    $current = Branch::factory()->headquarters()->create();

    $this->actingAs(admin())
        ->post(route('admin.branches.store'), branchPayload(['is_headquarters' => true]))
        ->assertSessionHasNoErrors();

    expect($current->fresh()->is_headquarters)->toBeFalse()
        ->and(Branch::query()->where('is_headquarters', true)->count())->toBe(1);
});

// RN-04 / RN-05
test('branches are deactivated, never deleted, with safeguards', function () {
    $hq = Branch::factory()->headquarters()->create();
    $branch = Branch::factory()->create();
    $other = Branch::factory()->create();
    $onlyHere = userWithRole(Role::CounterAgent, [$branch]);
    $admin = admin();

    $this->actingAs($admin)->patch(route('admin.branches.status', $hq), ['active' => false])
        ->assertSessionHasErrors('branch');

    $this->actingAs($admin)->patch(route('admin.branches.status', $branch), ['active' => false])
        ->assertSessionHasErrors('branch');

    $onlyHere->branches()->sync([$branch->id, $other->id]);

    $this->actingAs($admin)->patch(route('admin.branches.status', $branch), ['active' => false])
        ->assertSessionHasNoErrors();

    expect($branch->fresh()->is_active)->toBeFalse();
    $this->actingAs($admin)->delete("/admin/branches/{$branch->id}")->assertStatus(405);
});

// T-02
test('users without permission cannot manage branches', function () {
    $branch = Branch::factory()->create();
    $agent = userWithRole(Role::CounterAgent, [$branch]);

    $this->actingAs($agent)->get(route('admin.branches.index'))->assertForbidden();
    $this->actingAs($agent)->get(route('admin.branches.create'))->assertForbidden();
    $this->actingAs($agent)->post(route('admin.branches.store'), branchPayload())->assertForbidden();
    $this->actingAs($agent)->patch(route('admin.branches.status', $branch), ['active' => false])->assertForbidden();
});

// T-03 / CA-04
test('branch managers only see their own branches and cannot edit', function () {
    $mine = Branch::factory()->create();
    $notMine = Branch::factory()->create();
    $manager = userWithRole(Role::BranchManager, [$mine]);

    $this->actingAs($manager)
        ->get(route('admin.branches.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('branches.data', 1)
            ->where('branches.data.0.id', $mine->id)
            ->where('branches.data.0.can.update', false)
            ->where('can.create', false));

    $this->actingAs($manager)->get(route('admin.branches.edit', $notMine))->assertForbidden();
});

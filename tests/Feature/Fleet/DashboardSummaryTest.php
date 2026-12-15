<?php

use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use Inertia\Testing\AssertableInertia as Assert;

// RF-13
test('dashboard shows the fleet summary for the active branch', function () {
    [$own, $other] = Branch::factory()->count(2)->create();
    $manager = userWithRole(Role::BranchManager, [$own]);
    vehicleIn($own);
    vehicleIn($own, ['status_id' => unavailableStatus('maintenance')->id]);
    vehicleIn($other);

    $this->actingAs($manager)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('fleet.total', 2)
            ->has('fleet.by_status', 2));
});

test('dashboard omits the fleet summary without permission', function () {
    $user = userWithRole(Role::CounterAgent, [Branch::factory()->create()]);
    $user->syncRoles([]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('fleet', null));
});

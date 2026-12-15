<?php

use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Fleet\Domain\Models\VehicleMake;
use App\Modules\Fleet\Domain\Models\VehicleModel;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use Inertia\Testing\AssertableInertia as Assert;

// RF-01 / RF-02
test('headquarters manages categories; code is unique and immutable', function () {
    $this->actingAs(admin())
        ->post(route('fleet.categories.store'), ['code' => 'suv', 'name' => 'SUV', 'acriss_code' => 'ifar', 'is_active' => '1'])
        ->assertSessionHasNoErrors();

    $category = VehicleCategory::query()->sole();
    expect($category->code)->toBe('SUV')->and($category->acriss_code)->toBe('IFAR');

    $this->actingAs(admin())
        ->post(route('fleet.categories.store'), ['code' => 'SUV', 'name' => 'Outra', 'is_active' => '1'])
        ->assertSessionHasErrors('code');

    $this->actingAs(admin())
        ->put(route('fleet.categories.update', $category), ['code' => 'XXX', 'name' => 'SUV Premium', 'is_active' => '0'])
        ->assertSessionHasErrors();

    $this->actingAs(admin())
        ->put(route('fleet.categories.update', $category), ['name' => 'SUV Premium', 'is_active' => '0'])
        ->assertSessionHasNoErrors();

    $category->refresh();
    expect($category->code)->toBe('SUV')->and($category->name)->toBe('SUV Premium')->and($category->is_active)->toBeFalse();

    $this->actingAs(admin())
        ->get(route('fleet.categories.index'))
        ->assertInertia(fn (Assert $page) => $page->component('fleet/categories/index')->has('categories.data', 1));
});

test('headquarters manages the make/model catalogue; model names are unique per make', function () {
    $this->actingAs(admin())->post(route('fleet.makes.store'), ['name' => 'Toyota', 'is_active' => '1'])->assertSessionHasNoErrors();
    $make = VehicleMake::query()->sole();

    $this->actingAs(admin())->post(route('fleet.models.store', $make), ['name' => 'Hilux', 'is_active' => '1'])->assertSessionHasNoErrors();
    $this->actingAs(admin())->post(route('fleet.models.store', $make), ['name' => 'Hilux', 'is_active' => '1'])->assertSessionHasErrors('name');

    $model = VehicleModel::query()->sole();
    $this->actingAs(admin())->put(route('fleet.models.update', $model), ['name' => 'Hilux GD6', 'is_active' => '0'])->assertSessionHasNoErrors();
    expect($model->fresh()->name)->toBe('Hilux GD6')->and($model->fresh()->is_active)->toBeFalse();

    $this->actingAs(admin())
        ->get(route('fleet.makes.index'))
        ->assertInertia(fn (Assert $page) => $page->component('fleet/makes/index')->has('makes.data.0.models', 1));
});

test('fleet technician cannot manage categories or the catalogue', function () {
    $tech = userWithRole(Role::FleetTechnician, [Branch::factory()->create()]);

    $this->actingAs($tech)->post(route('fleet.categories.store'), ['code' => 'X', 'name' => 'X'])->assertForbidden();
    $this->actingAs($tech)->post(route('fleet.makes.store'), ['name' => 'X'])->assertForbidden();
});

<?php

use App\Models\User;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature', 'Unit/Modules');

/**
 * Cria um utilizador com papel e delegações. Papéis com MFA obrigatório recebem MFA configurado,
 * excepto se $withMfa = false.
 *
 * @param  list<Branch>  $branches
 */
function userWithRole(Role $role, array $branches = [], ?bool $withMfa = null, array $attributes = []): User
{
    if (! RoleModel::query()->exists()) {
        (new RolesAndPermissionsSeeder)->run();
    }

    $factory = User::factory();

    if ($withMfa ?? $role->requiresMfa()) {
        $factory = $factory->withTwoFactor();
    }

    $user = $factory->create($attributes);
    $user->assignRole($role->value);
    $user->branches()->sync(array_map(fn (Branch $b) => $b->id, $branches));

    return $user;
}

function admin(): User
{
    return userWithRole(Role::SystemAdministrator);
}

require_once __DIR__.'/Feature/Fleet/helpers.php';
require_once __DIR__.'/Feature/Customers/helpers.php';
require_once __DIR__.'/Feature/Pricing/helpers.php';
require_once __DIR__.'/Feature/Reservations/helpers.php';
require_once __DIR__.'/Feature/Rentals/helpers.php';
require_once __DIR__.'/Feature/Billing/helpers.php';

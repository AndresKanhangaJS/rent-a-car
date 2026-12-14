<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Enums\Province;
use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Database\Seeder;

/**
 * Dados de DEMONSTRAÇÃO para desenvolvimento. Nunca executar em produção.
 * Password de todos os utilizadores: "password".
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        if (app()->isProduction()) {
            return;
        }

        $hq = Branch::factory()->headquarters()->create([
            'code' => 'LDA-SEDE', 'name' => 'Sede — Luanda', 'province' => Province::Luanda, 'municipality' => 'Luanda',
        ]);
        $benguela = Branch::factory()->create([
            'code' => 'BGL-01', 'name' => 'Benguela Centro', 'province' => Province::Benguela, 'municipality' => 'Benguela',
        ]);
        $lubango = Branch::factory()->create([
            'code' => 'HLA-01', 'name' => 'Lubango', 'province' => Province::Huila, 'municipality' => 'Lubango',
        ]);

        $users = [
            ['admin@rentacar.test', 'Administrador Demo', Role::SystemAdministrator, []],
            ['direccao@rentacar.test', 'Direcção Demo', Role::Management, []],
            ['auditor@rentacar.test', 'Auditor Demo', Role::Auditor, []],
            ['gestor@rentacar.test', 'Gestor Benguela', Role::BranchManager, [$benguela->id]],
            ['balcao@rentacar.test', 'Agente Balcão', Role::CounterAgent, [$benguela->id, $lubango->id]],
            ['frota@rentacar.test', 'Técnico Frota', Role::FleetTechnician, [$hq->id]],
        ];

        foreach ($users as [$email, $name, $role, $branches]) {
            $user = User::factory()->create(['email' => $email, 'name' => $name]);
            $user->assignRole($role->value);
            $user->branches()->sync($branches);
        }
    }
}

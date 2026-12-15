<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Fleet\Application\Actions\RegisterVehicle;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Fleet\Domain\Models\VehicleMake;
use App\Modules\Fleet\Domain\Models\VehicleModel;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Enums\Province;
use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;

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

        $this->seedFleet([$hq, $benguela, $lubango]);
    }

    /** @param  list<Branch>  $branches */
    private function seedFleet(array $branches): void
    {
        $categories = collect([
            ['ECO', 'Económico', 'ECMR'],
            ['SUV', 'SUV', 'IFAR'],
            ['4X4', 'Pick-up 4x4', 'PPMD'],
            ['MINI', 'Minibus', 'FVMR'],
        ])->map(fn (array $c) => VehicleCategory::factory()->create(['code' => $c[0], 'name' => $c[1], 'acriss_code' => $c[2]]));

        $catalog = [
            'Toyota' => ['Hilux', 'Land Cruiser', 'Corolla', 'Hiace'],
            'Hyundai' => ['i10', 'Tucson'],
            'Suzuki' => ['Swift', 'Jimny'],
            'Mitsubishi' => ['L200', 'Pajero'],
        ];
        $models = collect();
        foreach ($catalog as $make => $names) {
            $m = VehicleMake::factory()->create(['name' => $make]);
            foreach ($names as $name) {
                $models->push(VehicleModel::factory()->create(['make_id' => $m->id, 'name' => $name]));
            }
        }

        // Pela Action, para os dados de demonstração terem histórico de estado e km (CA-01).
        $register = app(RegisterVehicle::class);

        foreach ($branches as $branch) {
            for ($i = 0; $i < 12; $i++) {
                $vehicle = Vehicle::factory()->make([
                    'branch_id' => $branch->id,
                    'category_id' => $categories->random()->id,
                    'model_id' => $models->random()->id,
                ]);

                $register->handle(Arr::except($vehicle->getAttributes(), ['status_id', 'plate_normalized']), null);
            }
        }
    }
}

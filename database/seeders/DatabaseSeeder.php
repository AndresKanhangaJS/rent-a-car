<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Customers\Domain\Models\CustomerBlockReason;
use App\Modules\Customers\Domain\Models\Driver;
use App\Modules\Fleet\Application\Actions\RegisterVehicle;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Fleet\Domain\Models\VehicleMake;
use App\Modules\Fleet\Domain\Models\VehicleModel;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Enums\Province;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Pricing\Domain\Models\CorporateAgreement;
use App\Modules\Pricing\Domain\Models\Extra;
use App\Modules\Pricing\Domain\Models\RatePlan;
use App\Modules\Pricing\Domain\Models\RatePlanItem;
use App\Modules\Pricing\Domain\Models\Season;
use App\Modules\Pricing\Domain\Models\TaxRate;
use App\Modules\Reservations\Application\Actions\SaveReservation;
use App\Modules\Reservations\Domain\Models\BranchReservationSettings;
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
            'code' => 'LDA-SEDE', 'name' => 'Sede Luanda', 'province' => Province::Luanda, 'municipality' => 'Luanda',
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
            ['central@rentacar.test', 'Central de Reservas', Role::ReservationsAgent, []],
        ];

        foreach ($users as [$email, $name, $role, $branches]) {
            $user = User::factory()->create(['email' => $email, 'name' => $name]);
            $user->assignRole($role->value);
            $user->branches()->sync($branches);
        }

        $this->seedFleet([$hq, $benguela, $lubango]);
        $this->seedCustomers([$hq, $benguela, $lubango]);
        $this->seedPricing([$hq, $benguela, $lubango]);
        $this->seedReservations([$hq, $benguela, $lubango]);
    }

    /**
     * Reservas de demonstração (penalizações fictícias, só para mostrar o fluxo).
     *
     * @param  list<Branch>  $branches
     */
    private function seedReservations(array $branches): void
    {
        $admin = User::query()->where('email', 'admin@rentacar.test')->firstOrFail();
        $save = app(SaveReservation::class);

        foreach ($branches as $branch) {
            BranchReservationSettings::query()->create([
                'branch_id' => $branch->id, 'cancellation_fee_type' => 'percent', 'cancellation_fee_bp' => 2000,
                'no_show_fee_type' => 'percent', 'no_show_fee_bp' => 5000,
            ]);

            $categoryIds = Vehicle::query()->where('branch_id', $branch->id)->distinct()->limit(2)->pluck('category_id');
            $customers = Customer::query()->where('branch_id', $branch->id)->where('type', 'individual')->limit(4)->pluck('id');

            foreach ($customers as $i => $customerId) {
                $pickup = now('Africa/Luanda')->addDays(2 + $i * 3)->setTime(9, 0);
                $save->handle([
                    'branch_id' => $branch->id, 'customer_id' => $customerId, 'return_branch_id' => $branch->id,
                    'category_id' => $categoryIds[$i % max(1, $categoryIds->count())], 'pickup_at' => $pickup->format('Y-m-d\TH:i'),
                    'return_at' => $pickup->addDays(3)->format('Y-m-d\TH:i'), 'manual_discount_bp' => 0,
                ], $admin, null, $i % 2 === 0);
            }
        }
    }

    /**
     * Preços de demonstração (valores fictícios; a taxa de imposto é só exemplo — configurar a real na sede).
     *
     * @param  list<Branch>  $branches
     */
    private function seedPricing(array $branches): void
    {
        TaxRate::query()->create(['code' => 'IVA', 'name' => 'IVA (demonstração)', 'rate_bp' => 1400, 'valid_from' => '2020-01-01']);
        $categories = VehicleCategory::query()->orderBy('id')->get();

        foreach ($branches as $n => $branch) {
            $plan = RatePlan::query()->create([
                'branch_id' => $branch->id, 'code' => 'BASE', 'name' => 'Tarifário base', 'currency' => 'AOA',
                'prices_include_tax' => true, 'tax_code' => 'IVA', 'valid_from' => '2026-01-01', 'is_active' => true,
            ]);

            foreach ($categories as $i => $category) {
                $daily = (15_000 + 5_000 * $i) * (100 - 5 * $n) / 100;
                $item = RatePlanItem::query()->create([
                    'rate_plan_id' => $plan->id, 'branch_id' => $branch->id, 'target_type' => 'category', 'target_id' => $category->id,
                    'km_included_per_day' => 200, 'extra_km_amount' => 15_000, 'deposit_amount' => (int) ($daily * 10 * 100),
                ]);
                foreach ([['hour', 0, 24, $daily / 6], ['day', 24, 72, $daily], ['day', 72, 168, $daily * 0.9], ['week', 168, 720, $daily * 6], ['month', 720, null, $daily * 22]] as [$unit, $from, $to, $amount]) {
                    $item->bands()->create(['unit' => $unit, 'from_hours' => $from, 'to_hours' => $to, 'amount' => (int) round($amount) * 100]);
                }
            }

            Season::query()->create(['branch_id' => $branch->id, 'name' => 'Natal e Ano Novo', 'starts_on' => '2026-12-20', 'ends_on' => '2027-01-05', 'recurs_yearly' => true, 'priority' => 10, 'mode' => 'percent', 'adjustment_bp' => 2000]);

            foreach ([['MOT', 'Motorista', 'day', 25_000, null, 1], ['COND', 'Condutor adicional', 'rental', 10_000, null, 3], ['CAD', 'Cadeira de criança', 'day', 2_500, 15_000, 2], ['GPS', 'GPS', 'day', 2_000, 12_000, 1], ['AER', 'Taxa de aeroporto', 'rental', 5_000, null, 1]] as [$code, $name, $unit, $amount, $max, $qty]) {
                Extra::query()->create(['branch_id' => $branch->id, 'code' => $code, 'name' => $name, 'charge_unit' => $unit, 'amount' => $amount * 100, 'max_amount' => $max === null ? null : $max * 100, 'max_quantity' => $qty]);
            }

            $company = Customer::query()->withoutGlobalScopes()->where('branch_id', $branch->id)->where('type', 'company')->orderBy('id')->first();
            if ($company !== null) {
                CorporateAgreement::query()->create(['branch_id' => $branch->id, 'customer_id' => $company->id, 'code' => 'ACORDO-01', 'valid_from' => '2026-01-01', 'mode' => 'discount', 'discount_bp' => 1000, 'deposit_amount' => 0]);
            }
        }
    }

    /** @param  list<Branch>  $branches */
    private function seedCustomers(array $branches): void
    {
        foreach (['Pagamentos em atraso', 'Danos não pagos', 'Uso indevido da viatura', 'Situação regularizada'] as $i => $name) {
            CustomerBlockReason::query()->create(['name' => $name, 'sort_order' => $i + 1]);
        }

        foreach ($branches as $branch) {
            Customer::factory()->count(15)->create(['branch_id' => $branch->id])
                ->each(fn (Customer $c) => Driver::factory()->create([
                    'customer_id' => $c->id, 'full_name' => $c->name, 'birth_date' => $c->individual()->value('birth_date'), 'is_primary' => true,
                ]));
            Customer::factory()->company()->count(4)->create(['branch_id' => $branch->id])
                ->each(fn (Customer $c) => Driver::factory()->count(2)->create(['customer_id' => $c->id]));
        }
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

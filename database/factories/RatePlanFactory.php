<?php

namespace Database\Factories;

use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Pricing\Domain\Models\RatePlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RatePlan> */
class RatePlanFactory extends Factory
{
    protected $model = RatePlan::class;

    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'code' => strtoupper(fake()->unique()->bothify('TAR-####')),
            'name' => 'Tarifário '.fake()->word(),
            'currency' => 'AOA',
            'prices_include_tax' => true,
            'tax_code' => 'IVA',
            'valid_from' => now()->subYear()->toDateString(),
            'is_active' => true,
        ];
    }
}

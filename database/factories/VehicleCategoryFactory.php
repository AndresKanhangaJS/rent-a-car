<?php

namespace Database\Factories;

use App\Modules\Fleet\Domain\Models\VehicleCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VehicleCategory>
 */
class VehicleCategoryFactory extends Factory
{
    protected $model = VehicleCategory::class;

    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('CAT-###')),
            'name' => fake()->unique()->randomElement(['Económico', 'Compacto', 'SUV', 'Pick-up 4x4', 'Minibus', 'Executivo', 'Familiar', 'Utilitário']).' '.fake()->unique()->numberBetween(1, 9999),
            'acriss_code' => null,
            'description' => null,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}

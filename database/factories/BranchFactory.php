<?php

namespace Database\Factories;

use App\Modules\Organization\Domain\Enums\Province;
use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    public function definition(): array
    {
        $city = fake()->unique()->city();

        return [
            'code' => strtoupper(fake()->unique()->bothify('??-##')),
            'name' => 'Delegação '.$city,
            'is_headquarters' => false,
            'province' => fake()->randomElement(Province::cases()),
            'municipality' => $city,
            'address' => fake()->streetAddress(),
            'phone' => '+244 9'.fake()->numerify('## ### ###'),
            'email' => fake()->unique()->safeEmail(),
            'is_active' => true,
        ];
    }

    public function headquarters(): static
    {
        return $this->state(['is_headquarters' => true]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}

<?php

namespace Database\Factories;

use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Customers\Domain\Models\Driver;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Driver> */
class DriverFactory extends Factory
{
    protected $model = Driver::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'full_name' => fake()->name(),
            'birth_date' => fake()->dateTimeBetween('-60 years', '-20 years')->format('Y-m-d'),
            'licence_number' => strtoupper(fake()->unique()->bothify('LD-#######')),
            'licence_country' => 'AO',
            'licence_issued_on' => now()->subYears(5)->toDateString(),
            'licence_expires_on' => now()->addYears(5)->toDateString(),
            'is_primary' => false,
            'is_active' => true,
        ];
    }
}

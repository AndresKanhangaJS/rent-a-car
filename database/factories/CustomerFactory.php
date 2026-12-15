<?php

namespace Database\Factories;

use App\Modules\Customers\Domain\Enums\CustomerType;
use App\Modules\Customers\Domain\Enums\IdDocumentType;
use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Dados fictícios (nunca dados reais — CLAUDE.md). Por defeito: particular com documento.
 *
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    public function definition(): array
    {
        $phone = '+244 9'.fake()->numerify('## ### ###');

        return [
            'branch_id' => Branch::factory(),
            'type' => CustomerType::Individual,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => $phone,
            'phone_normalized' => Customer::normalizePhone($phone),
            'address' => fake()->streetAddress(),
            'city' => 'Luanda',
            'country' => 'AO',
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Customer $customer) {
            if ($customer->type === CustomerType::Company) {
                $customer->company()->create(['contact_name' => fake()->name()]);

                return;
            }

            $number = strtoupper(fake()->unique()->bothify('#########LA###'));
            $customer->individual()->create([
                'branch_id' => $customer->branch_id,
                'birth_date' => fake()->dateTimeBetween('-70 years', '-20 years')->format('Y-m-d'),
                'nationality' => 'AO',
                'id_document_type' => IdDocumentType::IdentityCard,
                'id_document_number' => $number,
                'id_document_number_normalized' => $number,
                'id_document_country' => 'AO',
                'id_document_expires_on' => now()->addYears(3)->toDateString(),
            ]);
        });
    }

    public function company(): static
    {
        return $this->state(function () {
            $nif = fake()->unique()->numerify('5#########');

            return ['type' => CustomerType::Company, 'name' => fake()->company(), 'nif' => $nif, 'nif_normalized' => $nif];
        });
    }
}

<?php

namespace Database\Factories;

use App\Modules\Fleet\Domain\Enums\FuelType;
use App\Modules\Fleet\Domain\Enums\Ownership;
use App\Modules\Fleet\Domain\Enums\SystemStatus;
use App\Modules\Fleet\Domain\Enums\Transmission;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Fleet\Domain\Models\VehicleModel;
use App\Modules\Fleet\Domain\Models\VehicleStatus;
use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Dados fictícios (nunca dados reais — CLAUDE.md).
 *
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    protected $model = Vehicle::class;

    public function definition(): array
    {
        $plate = strtoupper(fake()->unique()->bothify('LD-##-##-??'));

        return [
            'branch_id' => Branch::factory(),
            'category_id' => VehicleCategory::factory(),
            'model_id' => VehicleModel::factory(),
            'status_id' => fn () => VehicleStatus::system(SystemStatus::Available)->id,
            'plate' => $plate,
            'plate_country' => 'AO',
            'plate_normalized' => Vehicle::normalizePlate($plate),
            'vin' => self::vin(),
            'year' => fake()->numberBetween(2015, (int) date('Y')),
            'colour' => fake()->randomElement(['Branco', 'Preto', 'Cinzento', 'Prata', 'Azul']),
            'fuel_type' => fake()->randomElement(FuelType::cases()),
            'transmission' => fake()->randomElement(Transmission::cases()),
            'seats' => fake()->randomElement([2, 5, 7, 9]),
            'odometer_km' => fake()->numberBetween(0, 150_000),
            'ownership' => Ownership::Owned,
        ];
    }

    /** VIN fictício válido no formato ISO 3779 (17 caracteres, sem I/O/Q). */
    public static function vin(): string
    {
        $chars = 'ABCDEFGHJKLMNPRSTUVWXYZ0123456789';

        return implode('', array_map(fn () => $chars[random_int(0, strlen($chars) - 1)], range(1, 17)));
    }

    public function status(SystemStatus|VehicleStatus $status): static
    {
        return $this->state(fn () => [
            'status_id' => $status instanceof VehicleStatus ? $status->id : VehicleStatus::system($status)->id,
        ]);
    }
}

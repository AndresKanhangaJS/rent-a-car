<?php

namespace Database\Factories;

use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Pricing\Domain\Enums\SeasonMode;
use App\Modules\Pricing\Domain\Models\Season;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Season> */
class SeasonFactory extends Factory
{
    protected $model = Season::class;

    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'name' => 'Época '.fake()->unique()->word(),
            'starts_on' => '2026-12-20',
            'ends_on' => '2027-01-05',
            'mode' => SeasonMode::Percent,
            'adjustment_bp' => 2000,
        ];
    }
}

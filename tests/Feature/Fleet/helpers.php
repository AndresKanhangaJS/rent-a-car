<?php

use App\Modules\Fleet\Domain\Enums\SystemStatus;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Fleet\Domain\Models\VehicleModel;
use App\Modules\Fleet\Domain\Models\VehicleStatus;
use App\Modules\Organization\Domain\Models\Branch;
use Database\Factories\VehicleFactory;

function vehiclePayload(Branch $branch, array $overrides = []): array
{
    return [
        'branch_id' => $branch->id,
        'category_id' => VehicleCategory::factory()->create()->id,
        'model_id' => VehicleModel::factory()->create()->id,
        'plate' => 'ld-12-34-ab',
        'plate_country' => 'ao',
        'vin' => VehicleFactory::vin(),
        'year' => 2022,
        'colour' => 'Branco',
        'fuel_type' => 'diesel',
        'transmission' => 'manual',
        'seats' => 5,
        'odometer_km' => 45000,
        'ownership' => 'owned',
        ...$overrides,
    ];
}

function vehicleIn(Branch $branch, array $attributes = []): Vehicle
{
    return Vehicle::factory()->create(['branch_id' => $branch->id, ...$attributes]);
}

function systemStatus(SystemStatus $status): VehicleStatus
{
    return VehicleStatus::system($status);
}

function unavailableStatus(string $code = 'maintenance'): VehicleStatus
{
    return VehicleStatus::query()->where('code', $code)->firstOrFail();
}

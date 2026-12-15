<?php

namespace Database\Factories;

use App\Modules\Fleet\Domain\Enums\TransferStatus;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleTransfer;
use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VehicleTransfer>
 */
class VehicleTransferFactory extends Factory
{
    protected $model = VehicleTransfer::class;

    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'from_branch_id' => fn (array $a) => Vehicle::query()->withoutGlobalScopes()->whereKey($a['vehicle_id'])->value('branch_id'),
            'to_branch_id' => Branch::factory(),
            'status' => TransferStatus::Requested,
            'requested_at' => now(),
        ];
    }
}

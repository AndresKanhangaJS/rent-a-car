<?php

namespace App\Modules\Pricing\Application\Actions;

use App\Modules\Pricing\Domain\Models\BranchPricingSettings;

/** RF-09: tolerância de atraso da delegação (P13). */
class SaveBranchPricingSettings
{
    public function handle(int $branchId, int $graceMinutes): BranchPricingSettings
    {
        $settings = BranchPricingSettings::query()->withoutGlobalScopes()->firstOrNew(['branch_id' => $branchId]);
        $settings->grace_minutes = $graceMinutes;
        $settings->save();

        return $settings;
    }
}

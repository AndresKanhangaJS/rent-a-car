<?php

namespace App\Modules\Pricing\Application\Actions;

use App\Modules\Pricing\Application\SinglePriceGuard;
use App\Modules\Pricing\Domain\Models\BranchPricingSettings;
use Illuminate\Support\Facades\DB;

/** RF-09: tolerância de atraso da delegação (P13). */
class SaveBranchPricingSettings
{
    public function handle(int $branchId, int $graceMinutes): BranchPricingSettings
    {
        return DB::transaction(function () use ($branchId, $graceMinutes) {
            // Garante a linha (sem corrida no insert) e serializa com as outras alterações de preços.
            SinglePriceGuard::lockBranch($branchId);

            /** @var BranchPricingSettings $settings */
            $settings = BranchPricingSettings::query()->withoutGlobalScopes()->findOrFail($branchId);
            $settings->grace_minutes = $graceMinutes;
            $settings->save(); // auditado (LogsPricingActivity)

            return $settings;
        });
    }
}

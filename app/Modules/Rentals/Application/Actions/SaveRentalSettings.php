<?php

namespace App\Modules\Rentals\Application\Actions;

use App\Models\User;
use App\Modules\Rentals\Domain\Models\BranchFuelRate;
use App\Modules\Rentals\Domain\Models\BranchRentalSettings;
use Illuminate\Support\Facades\DB;

/** RF-13: configuração da delegação (estado por defeito no check-in, C12; combustível por ¼ e categoria, C1). */
class SaveRentalSettings
{
    /**
     * @param  array{branch_id: int, default_return_status_id: int|null, fuel_currency: string, fuel_rates: array<int, int|null>}  $data
     */
    public function handle(array $data, User $by): BranchRentalSettings
    {
        return DB::transaction(function () use ($data, $by) {
            $settings = BranchRentalSettings::query()->withoutGlobalScopes()->lockForUpdate()->find($data['branch_id'])
                ?? new BranchRentalSettings(['branch_id' => $data['branch_id']]);
            $settings->fill(['default_return_status_id' => $data['default_return_status_id'], 'fuel_currency' => $data['fuel_currency']])->save();

            $before = BranchFuelRate::query()->withoutGlobalScopes()->where('branch_id', $data['branch_id'])->pluck('quarter_amount', 'category_id')->all();
            BranchFuelRate::query()->withoutGlobalScopes()->where('branch_id', $data['branch_id'])->delete();
            $after = array_filter($data['fuel_rates'], fn (?int $v) => $v !== null && $v > 0);
            foreach ($after as $categoryId => $amount) {
                BranchFuelRate::query()->create(['branch_id' => $data['branch_id'], 'category_id' => $categoryId, 'quarter_amount' => $amount]);
            }

            if ($before != $after) {
                activity('rentals')->event('fuel-rates-updated')->causedBy($by)
                    ->withProperties(['branch_id' => $data['branch_id'], 'before' => $before, 'after' => $after])->log('Valores de combustível actualizados');
            }

            return $settings;
        }, 3);
    }
}

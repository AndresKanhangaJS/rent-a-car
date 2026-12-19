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

            // C28: cada valor fica com a moeda em que foi gravado.
            $before = BranchFuelRate::query()->withoutGlobalScopes()->where('branch_id', $data['branch_id'])->get(['category_id', 'quarter_amount', 'currency'])
                ->mapWithKeys(fn (BranchFuelRate $r) => [$r->category_id => "{$r->quarter_amount} {$r->currency}"])->all();
            BranchFuelRate::query()->withoutGlobalScopes()->where('branch_id', $data['branch_id'])->delete();
            $after = [];
            foreach (array_filter($data['fuel_rates'], fn (?int $v) => $v !== null && $v > 0) as $categoryId => $amount) {
                BranchFuelRate::query()->create(['branch_id' => $data['branch_id'], 'category_id' => $categoryId, 'quarter_amount' => $amount, 'currency' => $data['fuel_currency']]);
                $after[$categoryId] = "{$amount} {$data['fuel_currency']}";
            }

            if ($before != $after) {
                activity('rentals')->event('fuel-rates-updated')->causedBy($by)
                    ->withProperties(['branch_id' => $data['branch_id'], 'before' => $before, 'after' => $after])->log('Valores de combustível actualizados');
            }

            return $settings;
        }, 3);
    }
}

<?php

namespace App\Modules\Reservations\Application\Actions;

use App\Modules\Reservations\Domain\Models\BranchReservationSettings;
use Illuminate\Support\Facades\DB;

/** RF-13: configuração da delegação. Campos de penalização sem uso ficam a null (CHECK na BD). */
class SaveReservationSettings
{
    /**
     * @param  array<string, mixed>  $data  validado
     */
    public function handle(array $data): BranchReservationSettings
    {
        foreach (['cancellation', 'no_show'] as $kind) {
            $type = $data["{$kind}_fee_type"];
            if ($type !== 'percent') {
                $data["{$kind}_fee_bp"] = null;
            }
            if ($type !== 'fixed') {
                $data["{$kind}_fee_amount"] = null;
            }
        }

        return DB::transaction(function () use ($data) {
            $branchId = (int) $data['branch_id'];
            $settings = BranchReservationSettings::query()->withoutGlobalScopes()->lockForUpdate()->find($branchId)
                ?? new BranchReservationSettings(['branch_id' => $branchId]);
            unset($data['branch_id']);
            $settings->fill($data)->save();

            return $settings;
        });
    }
}

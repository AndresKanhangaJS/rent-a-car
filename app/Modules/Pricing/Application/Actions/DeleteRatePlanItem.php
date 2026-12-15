<?php

namespace App\Modules\Pricing\Application\Actions;

use App\Modules\Pricing\Domain\Models\RatePlanBand;
use App\Modules\Pricing\Domain\Models\RatePlanItem;
use Illuminate\Support\Facades\DB;

/** Remove um item de preço. As cotações já gravadas são fotografias e não dependem dele (RN-11). */
class DeleteRatePlanItem
{
    public function handle(RatePlanItem $item): void
    {
        DB::transaction(function () use ($item) {
            $bands = $item->bands()->orderBy('from_hours')->get()
                ->map(fn (RatePlanBand $b) => ['unit' => $b->unit->value, 'from_hours' => $b->from_hours, 'to_hours' => $b->to_hours, 'amount' => $b->amount])
                ->all();

            // Histórico de preços (RF-12): o log do item não inclui os escalões.
            activity('pricing')->event('bands-deleted')->performedOn($item)
                ->withProperties(['rate_plan_id' => $item->rate_plan_id, 'bands' => $bands])
                ->log('Item de preço removido com os seus escalões');

            $item->bands()->delete();
            $item->delete();
        });
    }
}

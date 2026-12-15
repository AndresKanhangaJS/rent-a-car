<?php

namespace App\Modules\Pricing\Application\Actions;

use App\Modules\Pricing\Domain\Models\RatePlanItem;
use Illuminate\Support\Facades\DB;

/** Remove um item de preço. As cotações já gravadas são fotografias e não dependem dele (RN-11). Auditado. */
class DeleteRatePlanItem
{
    public function handle(RatePlanItem $item): void
    {
        DB::transaction(function () use ($item) {
            $item->bands()->delete();
            $item->delete();
        });
    }
}

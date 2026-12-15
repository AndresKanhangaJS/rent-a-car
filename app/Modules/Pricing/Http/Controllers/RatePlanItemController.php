<?php

namespace App\Modules\Pricing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Pricing\Application\Actions\DeleteRatePlanItem;
use App\Modules\Pricing\Application\Actions\SaveRatePlanItem;
use App\Modules\Pricing\Domain\Models\RatePlan;
use App\Modules\Pricing\Domain\Models\RatePlanItem;
use App\Modules\Pricing\Http\Requests\RatePlanItemRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class RatePlanItemController extends Controller
{
    public function store(RatePlanItemRequest $request, RatePlan $ratePlan, SaveRatePlanItem $save): RedirectResponse
    {
        $save->handle($ratePlan, $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Preço adicionado.']);

        return back();
    }

    public function update(RatePlanItemRequest $request, RatePlan $ratePlan, RatePlanItem $item, SaveRatePlanItem $save): RedirectResponse
    {
        abort_unless($item->rate_plan_id === $ratePlan->id, 404);
        $save->handle($ratePlan, $request->validated(), $item);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Preço actualizado.']);

        return back();
    }

    public function destroy(RatePlan $ratePlan, RatePlanItem $item, DeleteRatePlanItem $delete): RedirectResponse
    {
        Gate::authorize('update', $ratePlan);
        abort_unless($item->rate_plan_id === $ratePlan->id, 404);
        $delete->handle($item);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Preço removido.']);

        return back();
    }
}

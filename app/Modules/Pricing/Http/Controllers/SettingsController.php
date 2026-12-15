<?php

namespace App\Modules\Pricing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Pricing\Application\Actions\SaveBranchPricingSettings;
use App\Modules\Pricing\Http\Requests\PricingSettingsRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** RF-09: tolerância de atraso da delegação. */
class SettingsController extends Controller
{
    public function update(PricingSettingsRequest $request, SaveBranchPricingSettings $save): RedirectResponse
    {
        $save->handle((int) $request->validated('branch_id'), (int) $request->validated('grace_minutes'));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Configuração guardada.']);

        return back();
    }
}

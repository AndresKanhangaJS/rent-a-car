<?php

namespace App\Modules\Pricing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Pricing\Application\Actions\SaveBranchPricingSettings;
use App\Modules\Pricing\Domain\Models\RatePlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** RF-09: tolerância de atraso da delegação. */
class SettingsController extends Controller
{
    public function update(Request $request, SaveBranchPricingSettings $save): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'grace_minutes' => ['required', 'integer', 'min:0', 'max:720'],
        ], [], ['grace_minutes' => 'tolerância']);
        Gate::authorize('manageBranch', [RatePlan::class, (int) $validated['branch_id']]);

        $save->handle((int) $validated['branch_id'], (int) $validated['grace_minutes']);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Configuração guardada.']);

        return back();
    }
}

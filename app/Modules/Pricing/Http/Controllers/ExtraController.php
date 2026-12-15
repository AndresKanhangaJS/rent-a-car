<?php

namespace App\Modules\Pricing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Pricing\Application\Actions\SaveExtra;
use App\Modules\Pricing\Domain\Enums\ChargeUnit;
use App\Modules\Pricing\Domain\Models\Currency;
use App\Modules\Pricing\Domain\Models\Extra;
use App\Modules\Pricing\Http\Requests\ExtraRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ExtraController extends Controller
{
    use ResolvesPricingBranch;

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Extra::class);
        /** @var User $user */
        $user = $request->user();
        [$branchId, $branches] = $this->branchContext($request);
        $decimals = Currency::query()->pluck('decimals', 'code');

        return Inertia::render('pricing/extras/index', [
            'extras' => Extra::query()->where('branch_id', $branchId)->orderByDesc('is_active')->orderBy('name')->limit(500)->get()
                ->map(fn (Extra $e) => [
                    'id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'charge_unit' => $e->charge_unit->value,
                    'charge_unit_label' => $e->charge_unit->label(), 'currency' => $e->currency, 'decimals' => (int) ($decimals[$e->currency] ?? 2),
                    'amount' => $e->amount, 'max_amount' => $e->max_amount, 'max_quantity' => $e->max_quantity,
                    'tax_code' => $e->tax_code, 'is_active' => $e->is_active,
                ]),
            'filters' => ['branch' => (string) $branchId],
            'branches' => $branches,
            'options' => [...RatePlanController::planOptions(), 'units' => ChargeUnit::options()],
            'can' => ['manage' => $branchId > 0 && $user->can('manageBranch', [Extra::class, $branchId])],
        ]);
    }

    public function store(ExtraRequest $request, SaveExtra $save): RedirectResponse
    {
        $save->handle($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Extra criado.']);

        return back();
    }

    public function update(ExtraRequest $request, Extra $extra, SaveExtra $save): RedirectResponse
    {
        $save->handle($request->validated(), $extra);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Extra actualizado.']);

        return back();
    }
}

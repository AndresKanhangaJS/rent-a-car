<?php

namespace App\Modules\Pricing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Fleet\Application\Actions\PricingTargets;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Pricing\Application\Actions\QuotePrice;
use App\Modules\Pricing\Domain\Models\Currency;
use App\Modules\Pricing\Domain\Models\Extra;
use App\Modules\Pricing\Http\Requests\QuoteRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** RF-10: simulador de cotação (página) + cálculo (JSON). */
class QuoteController extends Controller
{
    use ResolvesPricingBranch;

    public function show(Request $request, PricingTargets $targets): Response
    {
        Gate::authorize(Permission::PricingView->value);
        [$branchId, $branches] = $this->branchContext($request);
        $fleet = $targets->options($branchId);

        return Inertia::render('pricing/quote', [
            'filters' => ['branch' => (string) $branchId],
            'branches' => $branches,
            'vehicles' => $fleet['vehicle'],
            'categories' => $fleet['category'],
            'extras' => Extra::query()->where('branch_id', $branchId)->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Extra $e) => ['id' => $e->id, 'name' => $e->name, 'currency' => $e->currency, 'max_quantity' => $e->max_quantity, 'charge_unit_label' => $e->charge_unit->label()]),
            'decimals' => Currency::query()->pluck('decimals', 'code'),
        ]);
    }

    public function store(QuoteRequest $request, QuotePrice $quote): JsonResponse
    {
        return response()->json($quote->handle($request->quoteInput()));
    }
}

<?php

namespace App\Modules\Pricing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Pricing\Application\Actions\SaveTaxRate;
use App\Modules\Pricing\Domain\Models\TaxRate;
use App\Modules\Pricing\Http\Requests\TaxRateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TaxRateController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize(Permission::PricingView->value);
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('pricing/tax-rates/index', [
            'rates' => TaxRate::query()->orderBy('code')->orderByDesc('valid_from')->limit(500)->get()
                ->map(fn (TaxRate $t) => [
                    'id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'rate_bp' => $t->rate_bp,
                    'valid_from' => $t->valid_from->toDateString(), 'valid_to' => $t->valid_to?->toDateString(), 'is_active' => $t->is_active,
                ]),
            'can' => ['manage' => $user->can(Permission::PricingTaxesManage->value)],
        ]);
    }

    public function store(TaxRateRequest $request, SaveTaxRate $save): RedirectResponse
    {
        $save->handle($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Taxa criada.']);

        return back();
    }

    public function update(TaxRateRequest $request, TaxRate $taxRate, SaveTaxRate $save): RedirectResponse
    {
        $save->handle($request->validated(), $taxRate);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Taxa actualizada.']);

        return back();
    }
}

<?php

namespace App\Modules\Pricing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Pricing\Application\Actions\SaveCurrency;
use App\Modules\Pricing\Domain\Models\Currency;
use App\Modules\Pricing\Http\Requests\CurrencyRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CurrencyController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize(Permission::PricingView->value);
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('pricing/currencies/index', [
            'currencies' => Currency::query()->orderByDesc('is_default')->orderBy('code')->get()
                ->map(fn (Currency $c) => [
                    'code' => $c->code, 'name' => $c->name, 'symbol' => $c->symbol, 'decimals' => $c->decimals,
                    'is_default' => $c->is_default, 'is_active' => $c->is_active,
                ]),
            'can' => ['manage' => $user->can(Permission::PricingCurrenciesManage->value)],
        ]);
    }

    public function store(CurrencyRequest $request, SaveCurrency $save): RedirectResponse
    {
        $save->handle($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Moeda registada.']);

        return back();
    }

    public function update(CurrencyRequest $request, Currency $currency, SaveCurrency $save): RedirectResponse
    {
        $save->handle($request->validated(), $currency);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Moeda actualizada.']);

        return back();
    }
}

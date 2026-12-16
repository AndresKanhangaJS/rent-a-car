<?php

namespace App\Modules\Rentals\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Fleet\Application\Actions\RentalFleet;
use App\Modules\Fleet\Application\Actions\ReservableFleet;
use App\Modules\Pricing\Application\Actions\BranchExtras;
use App\Modules\Rentals\Application\Actions\SaveRentalCatalog;
use App\Modules\Rentals\Application\Actions\SaveRentalSettings;
use App\Modules\Rentals\Domain\Models\BranchFuelRate;
use App\Modules\Rentals\Domain\Models\BranchRentalSettings;
use App\Modules\Rentals\Domain\Models\RentalChecklistItem;
use App\Modules\Rentals\Domain\Models\RentalContract;
use App\Modules\Rentals\Domain\Models\RentalSettings;
use App\Modules\Rentals\Http\Requests\RentalCatalogRequest;
use App\Modules\Rentals\Http\Requests\RentalSettingsRequest;
use App\Modules\Shared\Domain\Money\Amount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** RF-13: configuração da delegação; C11 / C13: configuração da sede. */
class RentalSettingsController extends Controller
{
    use ResolvesRentalBranch;

    public function edit(Request $request, RentalFleet $fleet, ReservableFleet $catalog, BranchExtras $extras): Response
    {
        /** @var User $user */
        $user = $request->user();
        [$branchId, $branches] = $this->branchContext($request);
        $canBranch = $branchId > 0 && $user->can('manageSettings', [RentalContract::class, $branchId]);
        $canCatalog = $user->can('manageCatalog', RentalContract::class);
        abort_unless($canBranch || $canCatalog, 403);

        $settings = BranchRentalSettings::forBranch($branchId);
        $decimals = $extras->decimals();
        $categories = $canBranch ? $catalog->options($branchId)['categories'] : [];
        $rates = BranchFuelRate::query()->withoutGlobalScopes()->where('branch_id', $branchId)->get(['category_id', 'quarter_amount', 'currency'])->keyBy('category_id');

        return Inertia::render('rentals/settings', [
            'branchId' => (string) $branchId,
            'branches' => $branches,
            'settings' => $canBranch ? [
                'default_return_status_id' => $settings->default_return_status_id !== null ? (string) $settings->default_return_status_id : '',
                'fuel_currency' => $settings->fuel_currency,
                'fuel_rates' => (object) collect($categories)->mapWithKeys(fn (array $c) => [
                    $c['value'] => isset($rates[(int) $c['value']]) ? Amount::toInput($rates[(int) $c['value']]->quarter_amount, $decimals[$rates[(int) $c['value']]->currency] ?? 2) : '',
                ])->all(),
                // C28: moeda em que cada valor foi gravado (a página assinala os que diferem da moeda escolhida).
                'fuel_rate_currencies' => (object) $rates->mapWithKeys(fn (BranchFuelRate $r) => [(string) $r->category_id => $r->currency])->all(),
            ] : null,
            'categories' => $categories,
            'statuses' => $fleet->returnStatuses(),
            'currencies' => $extras->currencies(),
            'catalog' => $canCatalog ? [
                'terms_text' => RentalSettings::current()->terms_text ?? '',
                'items' => RentalChecklistItem::query()->orderBy('sort_order')->orderBy('name')->get()
                    ->map(fn (RentalChecklistItem $i) => [
                        'id' => (string) $i->id, 'name' => $i->name, 'is_active' => $i->is_active,
                        'reference_amount' => $i->reference_amount !== null ? Amount::toInput($i->reference_amount, $decimals[(string) $i->currency] ?? 2) : '',
                        'currency' => $i->currency ?? 'AOA',
                    ])->values(),
            ] : null,
        ]);
    }

    public function update(RentalSettingsRequest $request, SaveRentalSettings $save): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $save->handle($request->settings(), $user);
        RentalController::toast('Configuração da delegação guardada.');

        return back();
    }

    public function catalog(RentalCatalogRequest $request, SaveRentalCatalog $save): RedirectResponse
    {
        $save->handle($request->catalog());
        RentalController::toast('Condições gerais e lista de verificação guardadas.');

        return back();
    }
}

<?php

namespace App\Modules\Pricing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Customers\Application\Actions\CustomerDirectory;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Pricing\Application\Actions\SaveCorporateAgreement;
use App\Modules\Pricing\Domain\Enums\AgreementMode;
use App\Modules\Pricing\Domain\Models\CorporateAgreement;
use App\Modules\Pricing\Domain\Models\RatePlan;
use App\Modules\Pricing\Http\Requests\CorporateAgreementRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AgreementController extends Controller
{
    use ResolvesPricingBranch;

    public function index(Request $request, CustomerDirectory $customers): Response
    {
        Gate::authorize('viewAny', CorporateAgreement::class);
        /** @var User $user */
        $user = $request->user();
        [$branchId, $branches] = $this->branchContext($request);

        $agreements = CorporateAgreement::query()->with('ratePlan:id,code,name')->where('branch_id', $branchId)
            ->orderByDesc('is_active')->orderBy('code')->limit(500)->get();
        $names = $customers->handle(array_values(array_unique(array_map('intval', $agreements->pluck('customer_id')->all()))));

        return Inertia::render('pricing/agreements/index', [
            'agreements' => $agreements->map(fn (CorporateAgreement $a) => [
                'id' => $a->id, 'code' => $a->code, 'customer_id' => $a->customer_id, 'customer' => $names[$a->customer_id]['name'] ?? '-',
                'valid_from' => $a->valid_from->toDateString(), 'valid_to' => $a->valid_to?->toDateString(),
                'mode' => $a->mode->value, 'mode_label' => $a->mode->label(), 'discount_bp' => $a->discount_bp,
                'rate_plan_id' => $a->rate_plan_id, 'rate_plan' => $a->ratePlan ? "{$a->ratePlan->code} - {$a->ratePlan->name}" : null,
                'deposit_amount' => $a->deposit_amount, 'km_included_per_day' => $a->km_included_per_day, 'unlimited_km' => $a->unlimited_km,
                'is_active' => $a->is_active, 'notes' => $a->notes,
            ]),
            'filters' => ['branch' => (string) $branchId],
            'branches' => $branches,
            'options' => [
                'modes' => AgreementMode::options(),
                'ratePlans' => RatePlan::query()->where('branch_id', $branchId)->orderBy('code')->get(['id', 'code', 'name'])
                    ->map(fn (RatePlan $p) => ['value' => (string) $p->id, 'label' => "{$p->code} - {$p->name}"])->values(),
            ],
            'can' => ['manage' => $branchId > 0 && $user->can('manageBranch', [CorporateAgreement::class, $branchId])],
        ]);
    }

    /** Pesquisa de empresas da delegação para o formulário (JSON). */
    public function companies(Request $request, CustomerDirectory $customers, BranchAccess $access): JsonResponse
    {
        Gate::authorize('create', CorporateAgreement::class);
        /** @var User $user */
        $user = $request->user();
        $branchId = $request->integer('branch');
        abort_unless($access->canAccess($user, $branchId), 403);

        return response()->json(['data' => $customers->searchCompanies($branchId, $request->string('q')->toString())]);
    }

    public function store(CorporateAgreementRequest $request, SaveCorporateAgreement $save): RedirectResponse
    {
        $save->handle($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Acordo criado.']);

        return back();
    }

    public function update(CorporateAgreementRequest $request, CorporateAgreement $agreement, SaveCorporateAgreement $save): RedirectResponse
    {
        $save->handle($request->validated(), $agreement);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Acordo actualizado.']);

        return back();
    }
}

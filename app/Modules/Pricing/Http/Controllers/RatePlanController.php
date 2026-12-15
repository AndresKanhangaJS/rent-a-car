<?php

namespace App\Modules\Pricing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Fleet\Application\Actions\PricingTargets;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Pricing\Application\Actions\CopyRatePlan;
use App\Modules\Pricing\Application\Actions\SaveRatePlan;
use App\Modules\Pricing\Domain\Enums\RateUnit;
use App\Modules\Pricing\Domain\Enums\SeasonMode;
use App\Modules\Pricing\Domain\Enums\TargetType;
use App\Modules\Pricing\Domain\Models\BranchPricingSettings;
use App\Modules\Pricing\Domain\Models\Currency;
use App\Modules\Pricing\Domain\Models\RatePlan;
use App\Modules\Pricing\Domain\Models\RatePlanBand;
use App\Modules\Pricing\Domain\Models\RatePlanItem;
use App\Modules\Pricing\Domain\Models\Season;
use App\Modules\Pricing\Domain\Models\TaxRate;
use App\Modules\Pricing\Http\Requests\CopyRatePlanRequest;
use App\Modules\Pricing\Http\Requests\RatePlanRequest;
use App\Modules\Shared\Http\ListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RatePlanController extends Controller
{
    use ResolvesPricingBranch;

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', RatePlan::class);
        /** @var User $user */
        $user = $request->user();
        [$branchId, $branches] = $this->branchContext($request);

        $list = ListQuery::fromRequest($request, ['code', 'name', 'valid_from'], 'code');
        $plans = $list->applySearch(RatePlan::query()->where('branch_id', $branchId), ['code', 'name'])
            ->withCount('items')
            ->orderBy($list->sort, $list->direction)->orderBy('id')
            ->paginate($list->perPage)->withQueryString()
            ->through(fn (RatePlan $p) => self::present($p) + ['items_count' => $p->items_count]);

        return Inertia::render('pricing/rate-plans/index', [
            'plans' => JsonResource::collection($plans),
            'filters' => [...$list->toArray(), 'branch' => (string) $branchId],
            'branches' => $branches,
            'settings' => ['grace_minutes' => (int) (BranchPricingSettings::query()->whereKey($branchId)->value('grace_minutes') ?? 0)],
            'options' => self::planOptions(),
            'can' => [
                'manage' => $branchId > 0 && $user->can('manageBranch', [RatePlan::class, $branchId]),
                'import' => $user->can('pricing.import'),
            ],
        ]);
    }

    public function store(RatePlanRequest $request, SaveRatePlan $save): RedirectResponse
    {
        $plan = $save->handle($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Tarifário {$plan->code} criado."]);

        return to_route('pricing.rate-plans.show', $plan);
    }

    public function show(Request $request, RatePlan $ratePlan, PricingTargets $targets): Response
    {
        Gate::authorize('view', $ratePlan);
        /** @var User $user */
        $user = $request->user();

        $items = RatePlanItem::query()->with(['bands', 'season:id,name'])->where('rate_plan_id', $ratePlan->id)
            ->orderBy('target_type')->orderBy('target_id')->orderBy('season_key')->get();

        $labels = [];
        foreach (TargetType::cases() as $type) {
            $ids = array_values(array_unique(array_map('intval', $items->where('target_type', $type)->pluck('target_id')->all())));
            $labels[$type->value] = $targets->handle($type->value, $ids, $ratePlan->branch_id);
        }

        $decimals = (int) (Currency::query()->whereKey($ratePlan->currency)->value('decimals') ?? 2);
        $canManage = $user->can('update', $ratePlan);

        return Inertia::render('pricing/rate-plans/show', [
            'plan' => self::present($ratePlan) + ['decimals' => $decimals],
            'items' => $items->map(fn (RatePlanItem $i) => [
                'id' => $i->id,
                'target_type' => $i->target_type->value,
                'target_type_label' => $i->target_type->label(),
                'target_id' => $i->target_id,
                'target_label' => $labels[$i->target_type->value][$i->target_id] ?? "#{$i->target_id} (removido)",
                'season_id' => $i->season_id,
                'season' => $i->season?->name,
                'km_included_per_day' => $i->km_included_per_day,
                'extra_km_amount' => $i->extra_km_amount,
                'deposit_amount' => $i->deposit_amount,
                'bands' => $i->bands->map(fn (RatePlanBand $b) => [
                    'unit' => $b->unit->value, 'unit_label' => $b->unit->label(), 'from_hours' => $b->from_hours, 'to_hours' => $b->to_hours, 'amount' => $b->amount,
                ])->values(),
            ])->values(),
            'options' => $canManage ? [
                ...self::planOptions(),
                'targets' => $targets->options($ratePlan->branch_id),
                'targetTypes' => TargetType::options(),
                'units' => RateUnit::options(),
                'seasons' => Season::query()->where('branch_id', $ratePlan->branch_id)->where('mode', SeasonMode::OwnPrices)
                    ->orderBy('name')->get(['id', 'name'])->map(fn (Season $s) => ['value' => (string) $s->id, 'label' => $s->name])->values(),
                'branches' => app(BranchAccess::class)->selectableBranches($user)
                    ->filter(fn ($b) => $user->can('manageBranch', [RatePlan::class, $b->id]))
                    ->map(fn ($b) => ['value' => (string) $b->id, 'label' => $b->name])->values(),
            ] : null,
            'can' => ['manage' => $canManage],
        ]);
    }

    public function update(RatePlanRequest $request, RatePlan $ratePlan, SaveRatePlan $save): RedirectResponse
    {
        $save->handle($request->validated(), $ratePlan);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tarifário actualizado.']);

        return back();
    }

    public function copy(CopyRatePlanRequest $request, RatePlan $ratePlan, CopyRatePlan $copy): RedirectResponse
    {
        $result = $copy->handle($ratePlan, $request->integer('branch_id'), (string) $request->validated('code'), (string) $request->validated('name'));
        Inertia::flash('toast', ['type' => $result['skipped'] > 0 ? 'warning' : 'success', 'message' => $result['skipped'] > 0
            ? "Tarifário copiado (inactivo). {$result['skipped']} preço(s) de viatura ou de época não foram copiados."
            : 'Tarifário copiado (inactivo). Reveja e active-o.']);

        return to_route('pricing.rate-plans.show', $result['plan']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(RatePlan $p): array
    {
        return [
            'id' => $p->id, 'branch_id' => $p->branch_id, 'code' => $p->code, 'name' => $p->name, 'currency' => $p->currency,
            'prices_include_tax' => $p->prices_include_tax, 'tax_code' => $p->tax_code,
            'valid_from' => $p->valid_from->toDateString(), 'valid_to' => $p->valid_to?->toDateString(),
            'min_hours' => $p->min_hours, 'max_hours' => $p->max_hours, 'is_active' => $p->is_active, 'notes' => $p->notes,
        ];
    }

    /**
     * @return array{currencies: list<array{value: string, label: string}>, taxCodes: list<array{value: string, label: string}>}
     */
    public static function planOptions(): array
    {
        return array_map('array_values', [
            'currencies' => Currency::query()->active()->orderByDesc('is_default')->orderBy('code')->get()
                ->map(fn (Currency $c) => ['value' => $c->code, 'label' => "{$c->code} - {$c->name}"])->values()->all(),
            'taxCodes' => TaxRate::query()->where('is_active', true)->orderBy('code')->get(['code', 'name'])->unique('code')
                ->map(fn (TaxRate $t) => ['value' => $t->code, 'label' => "{$t->code} - {$t->name}"])->values()->all(),
        ]);
    }
}

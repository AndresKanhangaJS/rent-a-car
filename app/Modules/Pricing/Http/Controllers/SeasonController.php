<?php

namespace App\Modules\Pricing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Pricing\Application\Actions\SaveSeason;
use App\Modules\Pricing\Domain\Enums\SeasonMode;
use App\Modules\Pricing\Domain\Models\Season;
use App\Modules\Pricing\Http\Requests\SeasonRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SeasonController extends Controller
{
    use ResolvesPricingBranch;

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Season::class);
        /** @var User $user */
        $user = $request->user();
        [$branchId, $branches] = $this->branchContext($request);

        return Inertia::render('pricing/seasons/index', [
            'seasons' => Season::query()->where('branch_id', $branchId)->orderByDesc('is_active')->orderBy('starts_on')->limit(500)->get()
                ->map(fn (Season $s) => [
                    'id' => $s->id, 'name' => $s->name, 'starts_on' => $s->starts_on->toDateString(), 'ends_on' => $s->ends_on->toDateString(),
                    'recurs_yearly' => $s->recurs_yearly, 'priority' => $s->priority, 'mode' => $s->mode->value, 'mode_label' => $s->mode->label(),
                    'adjustment_bp' => $s->adjustment_bp, 'is_active' => $s->is_active,
                ]),
            'filters' => ['branch' => (string) $branchId],
            'branches' => $branches,
            'modes' => SeasonMode::options(),
            'can' => ['manage' => $branchId > 0 && $user->can('manageBranch', [Season::class, $branchId])],
        ]);
    }

    public function store(SeasonRequest $request, SaveSeason $save): RedirectResponse
    {
        $save->handle($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Época criada.']);

        return back();
    }

    public function update(SeasonRequest $request, Season $season, SaveSeason $save): RedirectResponse
    {
        $save->handle($request->validated(), $season);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Época actualizada.']);

        return back();
    }
}

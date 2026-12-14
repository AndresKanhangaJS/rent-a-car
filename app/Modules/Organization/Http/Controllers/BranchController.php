<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Organization\Application\Actions\ChangeBranchStatus;
use App\Modules\Organization\Application\Actions\SaveBranch;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Organization\Domain\Enums\Province;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Organization\Http\Requests\BranchRequest;
use App\Modules\Organization\Http\Resources\BranchResource;
use App\Modules\Shared\Http\ListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BranchController extends Controller
{
    public function index(Request $request, BranchAccess $access): Response
    {
        Gate::authorize('viewAny', Branch::class);

        $list = ListQuery::fromRequest($request, ['code', 'name', 'province', 'created_at'], 'name');
        $status = $request->string('status')->toString();
        $province = Province::tryFrom($request->string('province')->toString());

        $query = Branch::query()->withCount('users');

        if (! $access->hasGlobalAccess($request->user())) {
            $query->whereIn('id', $access->branchIdsFor($request->user()));
        }

        $list->applySearch($query, ['code', 'name', 'municipality'])
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($province, fn ($q) => $q->where('province', $province))
            ->orderBy($list->sort, $list->direction)
            ->orderBy('id');

        return Inertia::render('admin/branches/index', [
            'branches' => BranchResource::collection($query->paginate($list->perPage)->withQueryString()),
            'filters' => [...$list->toArray(), 'status' => $status, 'province' => $province->value ?? ''],
            'provinces' => Province::options(),
            'can' => ['create' => $request->user()->can('create', Branch::class)],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Branch::class);

        return Inertia::render('admin/branches/form', [
            'branch' => null,
            'provinces' => Province::options(),
        ]);
    }

    public function store(BranchRequest $request, SaveBranch $save): RedirectResponse
    {
        $branch = $save->handle($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Delegação {$branch->code} criada."]);

        return to_route('admin.branches.index');
    }

    public function edit(Branch $branch): Response
    {
        Gate::authorize('update', $branch);

        return Inertia::render('admin/branches/form', [
            'branch' => BranchResource::make($branch),
            'provinces' => Province::options(),
        ]);
    }

    public function update(BranchRequest $request, Branch $branch, SaveBranch $save): RedirectResponse
    {
        $save->handle($request->validated(), $branch);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Delegação actualizada.']);

        return to_route('admin.branches.index');
    }

    public function updateStatus(Request $request, Branch $branch, ChangeBranchStatus $change): RedirectResponse
    {
        Gate::authorize('update', $branch);
        $request->validate(['active' => ['required', 'boolean']]);

        $change->handle($branch, $request->boolean('active'));

        Inertia::flash('toast', ['type' => 'success', 'message' => $branch->is_active ? 'Delegação activada.' : 'Delegação desactivada.']);

        return back();
    }
}

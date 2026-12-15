<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Application\Actions\SaveBlockReason;
use App\Modules\Customers\Domain\Models\CustomerBlockReason;
use App\Modules\Customers\Http\Requests\BlockReasonRequest;
use App\Modules\Identity\Domain\Enums\Permission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BlockReasonController extends Controller
{
    public function index(): Response
    {
        Gate::authorize(Permission::CustomerBlockReasonsManage->value);

        $usage = DB::table('customer_blocks')->selectRaw('reason_id, count(*) as total')->groupBy('reason_id')->pluck('total', 'reason_id');

        return Inertia::render('customers/block-reasons/index', [
            'reasons' => CustomerBlockReason::query()->orderBy('sort_order')->orderBy('name')->get()
                ->map(fn (CustomerBlockReason $r) => ['id' => $r->id, 'name' => $r->name, 'is_active' => $r->is_active, 'uses' => (int) ($usage[$r->id] ?? 0)]),
        ]);
    }

    public function store(BlockReasonRequest $request, SaveBlockReason $save): RedirectResponse
    {
        $save->handle($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Motivo criado.']);

        return back();
    }

    public function update(BlockReasonRequest $request, CustomerBlockReason $blockReason, SaveBlockReason $save): RedirectResponse
    {
        $save->handle($request->validated(), $blockReason);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Motivo actualizado.']);

        return back();
    }
}

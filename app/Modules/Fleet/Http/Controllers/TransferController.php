<?php

namespace App\Modules\Fleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Fleet\Application\Actions\CancelTransfer;
use App\Modules\Fleet\Application\Actions\DispatchTransfer;
use App\Modules\Fleet\Application\Actions\ReceiveTransfer;
use App\Modules\Fleet\Application\Actions\RequestTransfer;
use App\Modules\Fleet\Domain\Enums\FuelLevel;
use App\Modules\Fleet\Domain\Enums\TransferStatus;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleTransfer;
use App\Modules\Fleet\Http\Requests\TransferMovementRequest;
use App\Modules\Fleet\Http\Requests\TransferRequest;
use App\Modules\Fleet\Http\Resources\TransferResource;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Shared\Http\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TransferController extends Controller
{
    public function index(Request $request, BranchAccess $access): Response
    {
        Gate::authorize('viewAny', VehicleTransfer::class);
        /** @var User $user */
        $user = $request->user();

        $list = ListQuery::fromRequest($request, ['requested_at', 'expected_on'], 'requested_at', 'desc');
        $status = TransferStatus::tryFrom($request->string('status')->toString());
        $direction = $request->string('flow')->toString(); // outgoing | incoming
        $branch = $request->integer('branch') ?: null;

        $query = VehicleTransfer::query()
            ->with(['vehicle' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'plate', 'model_id', 'odometer_km']), 'vehicle.model:id,make_id,name', 'vehicle.model.make:id,name', 'fromBranch:id,code,name', 'toBranch:id,code,name'])
            ->when($status, fn (Builder $q) => $q->where('status', $status))
            ->when($branch && $direction === 'outgoing', fn (Builder $q) => $q->where('from_branch_id', $branch))
            ->when($branch && $direction === 'incoming', fn (Builder $q) => $q->where('to_branch_id', $branch))
            ->when($branch && ! in_array($direction, ['outgoing', 'incoming'], true), fn (Builder $q) => $q->where(fn ($w) => $w->where('from_branch_id', $branch)->orWhere('to_branch_id', $branch)))
            ->when($list->search !== '', fn (Builder $q) => $q->whereHas('vehicle', fn ($v) => $v->withoutGlobalScopes()->where('plate_normalized', 'like', '%'.addcslashes(Vehicle::normalizePlate($list->search), '%_\\').'%')))
            ->orderBy($list->sort, $list->direction)
            ->orderByDesc('id');

        return Inertia::render('fleet/transfers/index', [
            'transfers' => TransferResource::collection($query->paginate($list->perPage)->withQueryString()),
            'filters' => [...$list->toArray(), 'status' => $status->value ?? '', 'flow' => $direction, 'branch' => (string) ($branch ?? '')],
            'options' => [
                'statuses' => TransferStatus::options(),
                'branches' => $access->selectableBranches($user)->map(fn (Branch $b) => ['value' => (string) $b->id, 'label' => $b->name])->values(),
                'fuelLevels' => FuelLevel::options(),
            ],
        ]);
    }

    public function store(TransferRequest $request, RequestTransfer $requestTransfer): RedirectResponse
    {
        $vehicle = $request->vehicle();
        Gate::authorize('transfer', $vehicle);

        $requestTransfer->handle(
            $vehicle,
            Branch::query()->findOrFail($request->integer('to_branch_id')),
            $request->filled('expected_on') ? Carbon::parse($request->string('expected_on')->toString()) : null,
            $request->validated('notes'),
            $request->user(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Transferência pedida.']);

        return back();
    }

    public function dispatch(TransferMovementRequest $request, VehicleTransfer $transfer, DispatchTransfer $dispatch): RedirectResponse
    {
        $dispatch->handle($transfer, $request->integer('km'), FuelLevel::from($request->integer('fuel')), $request->validated('driver_name'), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Viatura expedida.']);

        return back();
    }

    public function receive(TransferMovementRequest $request, VehicleTransfer $transfer, ReceiveTransfer $receive): RedirectResponse
    {
        $receive->handle($transfer, $request->integer('km'), FuelLevel::from($request->integer('fuel')), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Viatura recebida.']);

        return back();
    }

    public function cancel(Request $request, VehicleTransfer $transfer, CancelTransfer $cancel): RedirectResponse
    {
        Gate::authorize('cancel', $transfer);
        $cancel->handle($transfer, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Transferência cancelada.']);

        return back();
    }
}

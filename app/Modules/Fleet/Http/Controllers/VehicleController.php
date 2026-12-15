<?php

namespace App\Modules\Fleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Fleet\Application\Actions\ChangeVehicleStatus;
use App\Modules\Fleet\Application\Actions\RecordOdometer;
use App\Modules\Fleet\Application\Actions\RegisterVehicle;
use App\Modules\Fleet\Application\Actions\UpdateVehicle;
use App\Modules\Fleet\Domain\Enums\FuelLevel;
use App\Modules\Fleet\Domain\Enums\FuelType;
use App\Modules\Fleet\Domain\Enums\Ownership;
use App\Modules\Fleet\Domain\Enums\Transmission;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Fleet\Domain\Models\VehicleMake;
use App\Modules\Fleet\Domain\Models\VehicleStatus;
use App\Modules\Fleet\Domain\Models\VehicleStatusChange;
use App\Modules\Fleet\Domain\Models\VehicleTransfer;
use App\Modules\Fleet\Domain\StatusTransitions;
use App\Modules\Fleet\Http\Requests\OdometerRequest;
use App\Modules\Fleet\Http\Requests\VehicleRequest;
use App\Modules\Fleet\Http\Requests\VehicleStatusChangeRequest;
use App\Modules\Fleet\Http\Resources\TransferResource;
use App\Modules\Fleet\Http\Resources\VehicleResource;
use App\Modules\Fleet\Http\Resources\VehicleStatusResource;
use App\Modules\Identity\Application\ActiveBranch;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Shared\Http\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class VehicleController extends Controller
{
    private const array LIST_RELATIONS = [
        'branch:id,code,name', 'category:id,code,name', 'model:id,make_id,name', 'model.make:id,name', 'status',
    ];

    public function index(Request $request, ActiveBranch $activeBranch, BranchAccess $access): Response
    {
        Gate::authorize('viewAny', Vehicle::class);
        /** @var User $user */
        $user = $request->user();

        $list = ListQuery::fromRequest($request, ['plate', 'year', 'odometer_km', 'created_at'], 'plate');
        // Sem parâmetro → delegação activa (spec Administração RF-08); `branch=` vazio → todas as acessíveis.
        $branch = $request->has('branch') ? $request->string('branch')->toString() : (string) ($activeBranch->get($user)->id ?? '');
        $filters = [
            'branch' => $branch,
            'category' => $request->string('category')->toString(),
            'status' => $request->string('status')->toString(),
            'fuel' => FuelType::tryFrom($request->string('fuel')->toString())->value ?? '',
        ];

        $query = Vehicle::query()
            ->with(self::LIST_RELATIONS)
            ->when($filters['branch'] !== '', fn (Builder $q) => $q->where('branch_id', (int) $filters['branch']))
            ->when($filters['category'] !== '', fn (Builder $q) => $q->where('category_id', (int) $filters['category']))
            ->when($filters['status'] !== '', fn (Builder $q) => $q->where('status_id', (int) $filters['status']))
            ->when($filters['fuel'] !== '', fn (Builder $q) => $q->where('fuel_type', $filters['fuel']))
            ->when($list->search !== '', fn (Builder $q) => $this->search($q, $list->search))
            ->orderBy($list->sort, $list->direction)
            ->orderBy('id');

        return Inertia::render('fleet/vehicles/index', [
            'vehicles' => VehicleResource::collection($query->paginate($list->perPage)->withQueryString()),
            'filters' => [...$list->toArray(), ...$filters],
            'options' => [
                'branches' => $access->selectableBranches($user)->map(fn (Branch $b) => ['value' => (string) $b->id, 'label' => $b->name])->values(),
                'categories' => VehicleCategory::query()->orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name]),
                'statuses' => VehicleStatus::query()->orderBy('sort_order')->get(['id', 'name'])->map(fn ($s) => ['value' => (string) $s->id, 'label' => $s->name]),
                'fuels' => FuelType::options(),
            ],
            'can' => ['create' => $user->can('create', Vehicle::class), 'import' => $user->can('import', Vehicle::class)],
        ]);
    }

    public function create(Request $request, BranchAccess $access): Response
    {
        Gate::authorize('create', Vehicle::class);

        return Inertia::render('fleet/vehicles/form', [
            'vehicle' => null,
            'options' => $this->formOptions($request, $access),
        ]);
    }

    public function store(VehicleRequest $request, RegisterVehicle $register): RedirectResponse
    {
        $vehicle = $register->handle($request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Viatura {$vehicle->plate} registada."]);

        return to_route('fleet.vehicles.show', $vehicle);
    }

    public function show(Request $request, Vehicle $vehicle): Response
    {
        Gate::authorize('view', $vehicle);

        $vehicle->load(self::LIST_RELATIONS);

        $statusHistory = $vehicle->statusChanges()
            ->with(['fromStatus:id,name,colour', 'toStatus:id,name,colour', 'author:id,name'])
            ->orderByDesc('created_at')->orderByDesc('id')->limit(50)->get()
            ->map(fn (VehicleStatusChange $c) => [
                'id' => $c->id,
                'from' => $c->fromStatus?->name,
                'to' => $c->toStatus->name,
                'to_colour' => $c->toStatus->colour,
                'reason' => $c->reason,
                'author' => $c->author?->name,
                'created_at' => $c->created_at->toIso8601String(),
            ]);

        $odometer = $vehicle->odometerReadings()->with('author:id,name')->orderByDesc('created_at')->orderByDesc('id')->limit(20)->get()
            ->map(fn ($r) => ['id' => $r->id, 'km' => $r->km, 'source' => $r->source, 'author' => $r->author?->name, 'created_at' => $r->created_at->toIso8601String()]);

        $transfers = $vehicle->transfers()->withoutGlobalScopes()
            ->with(['fromBranch:id,code,name', 'toBranch:id,code,name'])
            ->orderByDesc('requested_at')->orderByDesc('id')->limit(20)->get();

        $statuses = VehicleStatus::query()->where('is_active', true)->orderBy('sort_order')->get();

        return Inertia::render('fleet/vehicles/show', [
            'vehicle' => VehicleResource::make($vehicle),
            'statusHistory' => $statusHistory,
            'odometerHistory' => $odometer,
            // Sem fleet.transfers.view (Balcão, Financeiro): só o resumo, sem observações nem motorista.
            'transfers' => $request->user()?->can('viewAny', VehicleTransfer::class)
                ? TransferResource::collection($transfers)
                : $transfers->map(fn (VehicleTransfer $t) => [
                    'id' => $t->id,
                    'status' => $t->status->value,
                    'status_label' => $t->status->label(),
                    'from_branch' => ['id' => $t->fromBranch->id, 'code' => $t->fromBranch->code, 'name' => $t->fromBranch->name],
                    'to_branch' => ['id' => $t->toBranch->id, 'code' => $t->toBranch->code, 'name' => $t->toBranch->name],
                    'requested_at' => $t->requested_at->toIso8601String(),
                    'dispatched_at' => $t->dispatched_at?->toIso8601String(),
                    'received_at' => $t->received_at?->toIso8601String(),
                ]),
            'nextStatuses' => VehicleStatusResource::collection(
                $statuses->filter(fn (VehicleStatus $s) => StatusTransitions::allowsManual($vehicle->status, $s))->values()
            ),
            'transferBranches' => Branch::query()->where('is_active', true)->whereKeyNot($vehicle->branch_id)
                ->orderBy('name')->get(['id', 'name'])->map(fn ($b) => ['value' => (string) $b->id, 'label' => $b->name]),
            'fuelLevels' => FuelLevel::options(),
        ]);
    }

    public function edit(Request $request, Vehicle $vehicle, BranchAccess $access): Response
    {
        Gate::authorize('update', $vehicle);

        return Inertia::render('fleet/vehicles/form', [
            'vehicle' => VehicleResource::make($vehicle->load(self::LIST_RELATIONS)),
            'options' => $this->formOptions($request, $access, $vehicle),
        ]);
    }

    public function update(VehicleRequest $request, Vehicle $vehicle, UpdateVehicle $update): RedirectResponse
    {
        $update->handle($vehicle, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Viatura actualizada.']);

        return to_route('fleet.vehicles.show', $vehicle);
    }

    public function updateStatus(VehicleStatusChangeRequest $request, Vehicle $vehicle, ChangeVehicleStatus $change): RedirectResponse
    {
        $status = $request->status();
        $change->handle($vehicle, $status, $request->validated('reason'), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Estado alterado para «{$status->name}»."]);

        return back();
    }

    public function recordOdometer(OdometerRequest $request, Vehicle $vehicle, RecordOdometer $record): RedirectResponse
    {
        $record->handle($vehicle, $request->integer('km'), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Quilometragem registada.']);

        return back();
    }

    /**
     * @param  Builder<Vehicle>  $query
     */
    private function search(Builder $query, string $term): void
    {
        $like = '%'.addcslashes($term, '%_\\').'%';
        $plate = '%'.addcslashes(Vehicle::normalizePlate($term), '%_\\').'%';

        $query->where(fn (Builder $q) => $q
            ->where('plate_normalized', 'like', $plate)
            ->orWhere('vin', 'like', $like)
            ->orWhereHas('model', fn (Builder $m) => $m->where('name', 'like', $like)
                ->orWhereHas('make', fn (Builder $mk) => $mk->where('name', 'like', $like))));
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(Request $request, BranchAccess $access, ?Vehicle $vehicle = null): array
    {
        /** @var User $user */
        $user = $request->user();

        return [
            'branches' => $access->selectableBranches($user)->map(fn (Branch $b) => ['value' => (string) $b->id, 'label' => $b->name])->values(),
            'categories' => VehicleCategory::query()
                ->where(fn ($q) => $q->where('is_active', true)->when($vehicle, fn ($q) => $q->orWhere('id', $vehicle->category_id)))
                ->orderBy('name')->get(['id', 'code', 'name'])
                ->map(fn ($c) => ['value' => (string) $c->id, 'label' => "{$c->name} ({$c->code})"]),
            'makes' => VehicleMake::query()
                ->where(fn ($q) => $q->where('is_active', true)->when($vehicle, fn ($q) => $q->orWhere('id', $vehicle->model->make_id)))
                ->with(['models' => fn ($q) => $q->where(fn ($q) => $q->where('is_active', true)->when($vehicle, fn ($q) => $q->orWhere('id', $vehicle->model_id)))->orderBy('name')->select(['id', 'make_id', 'name'])])
                ->orderBy('name')->get(['id', 'name'])
                ->map(fn (VehicleMake $m) => [
                    'value' => (string) $m->id,
                    'label' => $m->name,
                    'models' => $m->models->map(fn ($md) => ['value' => (string) $md->id, 'label' => $md->name])->values(),
                ]),
            'fuels' => FuelType::options(),
            'transmissions' => Transmission::options(),
            'ownerships' => Ownership::options(),
        ];
    }
}

<?php

namespace App\Modules\Rentals\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\Domain\Models\AuditEntry;
use App\Modules\Customers\Application\Actions\CustomerDirectory;
use App\Modules\Customers\Application\Actions\CustomerEligibility;
use App\Modules\Fleet\Application\Actions\RentalFleet;
use App\Modules\Fleet\Application\Actions\ReservableFleet;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Payments\Application\Actions\CustomerBalance;
use App\Modules\Payments\Application\Actions\DocumentBalance;
use App\Modules\Pricing\Application\Actions\BranchExtras;
use App\Modules\Pricing\Application\Actions\SettleRental;
use App\Modules\Rentals\Application\Actions\OpenRental;
use App\Modules\Rentals\Domain\Enums\AdjustmentKind;
use App\Modules\Rentals\Domain\Enums\ContractStatus;
use App\Modules\Rentals\Domain\Enums\DamageSeverity;
use App\Modules\Rentals\Domain\Enums\DamageType;
use App\Modules\Rentals\Domain\Enums\DamageZone;
use App\Modules\Rentals\Domain\Enums\DepositMethod;
use App\Modules\Rentals\Domain\Models\BranchRentalSettings;
use App\Modules\Rentals\Domain\Models\RentalAdjustment;
use App\Modules\Rentals\Domain\Models\RentalChecklistItem;
use App\Modules\Rentals\Domain\Models\RentalChecklistMark;
use App\Modules\Rentals\Domain\Models\RentalContract;
use App\Modules\Rentals\Domain\Models\RentalDamage;
use App\Modules\Rentals\Domain\Models\RentalExtension;
use App\Modules\Rentals\Domain\Models\RentalSettings;
use App\Modules\Rentals\Domain\Models\RentalVehicleSwap;
use App\Modules\Rentals\Http\Requests\RentalRequest;
use App\Modules\Reservations\Application\Actions\RentalCapacity;
use App\Modules\Reservations\Application\Actions\ReservationForRental;
use App\Modules\Shared\Http\ListQuery;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RentalController extends Controller
{
    use ResolvesRentalBranch;

    private const string TZ = 'Africa/Luanda';

    public function __construct(
        private readonly RentalFleet $fleet,
        private readonly ReservableFleet $catalog,
        private readonly CustomerDirectory $customers,
        private readonly BranchExtras $extras,
        private readonly SettleRental $settle,
    ) {}

    public function index(Request $request, BranchAccess $access): Response
    {
        Gate::authorize('viewAny', RentalContract::class);
        /** @var User $user */
        $user = $request->user();

        $list = ListQuery::fromRequest($request, ['created_at', 'number', 'expected_return_at', 'checked_out_at'], 'created_at', 'desc');
        $filters = [
            'branch' => $request->string('branch')->toString(),
            'status' => ContractStatus::tryFrom($request->string('status')->toString())->value ?? '',
            'late' => $request->boolean('late') ? '1' : '',
        ];
        $customerIds = $list->search !== '' ? $this->customers->idsMatching($access->branchIdsFor($user), $list->search) : [];
        $vehicleIds = $list->search !== '' ? $this->fleet->idsMatchingPlate($list->search) : [];

        $page = RentalContract::query()->with(['branch:id,name', 'returnBranch:id,name'])
            ->select(['id', 'branch_id', 'return_branch_id', 'number', 'status', 'customer_id', 'vehicle_id', 'checked_out_at', 'expected_return_at', 'total', 'currency', 'created_at'])
            ->when($filters['branch'] !== '', fn (Builder $q) => $q->where('branch_id', (int) $filters['branch']))
            ->when($filters['status'] !== '', fn (Builder $q) => $q->where('status', $filters['status']))
            ->when($filters['late'] !== '', fn (Builder $q) => $q->where('status', ContractStatus::Active)->where('expected_return_at', '<', now()))
            ->when($list->search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('number', 'like', addcslashes(mb_strtoupper($list->search), '%_\\').'%')
                ->when($customerIds !== [], fn (Builder $c) => $c->orWhereIn('customer_id', $customerIds))
                ->when($vehicleIds !== [], fn (Builder $c) => $c->orWhereIn('vehicle_id', $vehicleIds))))
            ->orderBy($list->sort, $list->direction)->orderByDesc('id')
            ->paginate($list->perPage)->withQueryString();

        $items = collect($page->items());
        $names = $this->customers->handle(array_values(array_map('intval', $items->pluck('customer_id')->unique()->all())));
        $plates = $this->fleet->labels(array_values(array_map('intval', $items->pluck('vehicle_id')->filter()->unique()->all())));

        return Inertia::render('rentals/index', [
            'contracts' => $page->through(fn (RentalContract $c) => [
                'id' => $c->id, 'number' => $c->number, 'status' => $c->status->value, 'status_label' => $c->status->label(), 'late' => $c->isLate(),
                'customer' => $names[$c->customer_id]['name'] ?? '-', 'vehicle' => $c->vehicle_id !== null ? ($plates[$c->vehicle_id] ?? '-') : null,
                'branch' => $c->branch->name, 'return_branch' => $c->returnBranch->name,
                'checked_out_at' => $c->checked_out_at?->toIso8601String(), 'expected_return_at' => $c->expected_return_at->toIso8601String(),
                'total' => $c->total, 'currency' => $c->currency,
            ]),
            'filters' => [...$list->toArray(), ...$filters],
            'options' => [
                'branches' => $access->selectableBranches($user)->map(fn (Branch $b) => ['value' => (string) $b->id, 'label' => $b->name])->values(),
                'statuses' => ContractStatus::options(),
            ],
            'decimals' => $this->extras->decimals(),
            'can' => ['create' => $user->can('create', RentalContract::class)],
        ]);
    }

    /** RF-02: contrato sem reserva. */
    public function create(Request $request): Response
    {
        Gate::authorize('create', RentalContract::class);
        [$branchId, $branches] = $this->branchContext($request);

        return Inertia::render('rentals/create', [
            'branchId' => (string) $branchId,
            'branches' => $branches,
            'returnBranches' => Branch::query()->active()->orderBy('name')->get(['id', 'name'])->map(fn (Branch $b) => ['value' => (string) $b->id, 'label' => $b->name])->values(),
            'vehicles' => $branchId > 0 ? $this->fleet->rentable($branchId) : [],
            'extras' => $branchId > 0 ? $this->extras->handle($branchId) : [],
        ]);
    }

    public function store(RentalRequest $request, OpenRental $open): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('createInBranch', [RentalContract::class, (int) $request->validated('branch_id')]), 403);

        [$contract, $warnings] = $open->handle($request->validated(), $user);
        self::toast("Contrato {$contract->number} aberto. Registe a entrega da viatura.", $warnings);

        return to_route('rentals.check-out', $contract);
    }

    /** RF-01: contrato a partir de uma reserva confirmada. */
    public function fromReservation(Request $request, int $reservation, ReservationForRental $reservations, OpenRental $open): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $branchId = $reservations->visibleBranch($reservation);
        abort_if($branchId === null, 404);
        abort_unless($user->can('createInBranch', [RentalContract::class, $branchId]), 403);

        [$contract, $warnings] = $open->handle(['branch_id' => $branchId, 'reservation_id' => $reservation], $user);
        self::toast("Contrato {$contract->number} aberto. Registe a entrega da viatura.", $warnings);

        return to_route('rentals.check-out', $contract);
    }

    public function show(Request $request, RentalContract $contract, RentalCapacity $capacity): Response
    {
        Gate::authorize('view', $contract);
        /** @var User $user */
        $user = $request->user();
        $c = $contract->load(['branch:id,name', 'returnBranch:id,name', 'actualReturnBranch:id,name', 'creator:id,name']);

        $swaps = RentalVehicleSwap::query()->where('contract_id', $c->id)->orderBy('id')->get();
        $vehicleIds = array_values(array_unique(array_filter([$c->vehicle_id, ...$swaps->pluck('from_vehicle_id')->all(), ...$swaps->pluck('to_vehicle_id')->all()])));
        $vehicles = $this->fleet->labels(array_map('intval', $vehicleIds));
        $labels = $this->catalog->labels(array_values(array_unique([$c->reserved_category_id, $c->category_id])), [], []);
        $additional = $c->additionalDrivers()->pluck('driver_id')->map(fn ($id) => (int) $id)->all();
        $drivers = $this->customers->driverNames(array_values(array_filter([$c->driver_id, ...$additional])));
        $profile = $this->customers->profile($c->customer_id);
        $items = RentalChecklistItem::query()->pluck('name', 'id');

        $history = AuditEntry::query()->with('causer')->where('subject_type', $c->getMorphClass())->where('subject_id', $c->id)
            ->orderByDesc('id')->limit(50)->get()
            ->map(fn (AuditEntry $a) => [
                'id' => $a->id, 'event' => $a->event, 'description' => $a->description,
                'causer' => $a->causer?->getAttribute('name'), 'created_at' => $a->created_at?->toIso8601String(),
            ]);

        $active = $c->status === ContractStatus::Active;
        $returned = $c->status === ContractStatus::Returned;

        // Pagamentos RF-08: resumo da conta do contrato (só para quem vê pagamentos).
        $viewer = request()->user();
        $payments = $viewer instanceof User && $viewer->hasPermissionTo(Permission::PaymentsView->value) ? ['account' => app(DocumentBalance::class)->handle($c->id)] : null;

        return Inertia::render('rentals/show', [
            'payments' => $payments,
            'contract' => [
                'id' => $c->id, 'number' => $c->number, 'status' => $c->status->value, 'status_label' => $c->status->label(), 'late' => $c->isLate(),
                'branch' => $c->branch->name, 'return_branch' => $c->returnBranch->name, 'actual_return_branch' => $c->actualReturnBranch?->name,
                'one_way' => $c->isOneWay(), 'reservation_id' => $c->reservation_id,
                'customer' => $profile === null ? null : ['id' => $profile['id'], 'name' => $profile['name'], 'email' => $profile['email']],
                'driver' => $c->driver_id !== null ? ($drivers[$c->driver_id] ?? '-') : null,
                'additional_drivers' => array_values(array_map(fn (int $id) => $drivers[$id] ?? '-', $additional)),
                'reserved_category' => $labels['categories'][$c->reserved_category_id] ?? '-', 'category' => $labels['categories'][$c->category_id] ?? '-',
                'vehicle' => $c->vehicle_id !== null ? ($vehicles[$c->vehicle_id] ?? '-') : null, 'upgrade_reason' => $c->upgrade_reason,
                'expected_return_at' => $c->expected_return_at->toIso8601String(), 'original_return_at' => $c->original_return_at->toIso8601String(),
                'expected_return_local' => self::local($c->expected_return_at),
                'checked_out_at' => $c->checked_out_at?->toIso8601String(), 'out_km' => $c->out_km, 'out_fuel' => $c->out_fuel,
                'checked_in_at' => $c->checked_in_at?->toIso8601String(), 'in_km' => $c->in_km, 'in_fuel' => $c->in_fuel,
                'return_time_reason' => $c->return_time_reason,
                'km_driven' => $c->in_km !== null ? $c->kmDriven() : null,
                'currency' => $c->currency, 'quote' => $c->quote, 'prices_include_tax' => (bool) ($c->quote['rate_plan']['prices_include_tax'] ?? true),
                'deposit_amount' => $c->deposit_amount, 'deposit_method' => $c->deposit_method?->label(), 'deposit_reference' => $c->deposit_reference,
                'settlement' => $c->settlement, 'total' => $c->total,
                'closed_at' => $c->closed_at?->toIso8601String(), 'cancelled_at' => $c->cancelled_at?->toIso8601String(), 'cancel_reason' => $c->cancel_reason,
                'notes' => $c->notes, 'created_by' => $c->creator->name, 'created_at' => $c->created_at?->toIso8601String(),
            ],
            'damages' => $c->damages()->withoutGlobalScopes()->orderBy('id')->get()->map(fn (RentalDamage $d) => [
                'id' => $d->id, 'stage' => $d->stage, 'zone' => $d->zone->label(), 'type' => $d->type->label(), 'severity' => $d->severity->label(),
                'description' => $d->description, 'amount' => $d->amount, 'status' => $d->status->value, 'status_label' => $d->status->label(),
                'vehicle' => $vehicles[$d->vehicle_id] ?? null,
            ]),
            'checklist' => $c->checklist()->get()->map(fn (RentalChecklistMark $m) => [
                'item_id' => $m->item_id, 'item' => $items[$m->item_id] ?? '-', 'stage' => (string) $m->getAttribute('stage'), 'present' => $m->present,
                'note' => $m->getAttribute('note'), 'amount' => $m->amount, 'status' => $m->status?->value, 'status_label' => $m->status?->label(),
            ]),
            'extensions' => RentalExtension::query()->where('contract_id', $c->id)->orderBy('id')->get()->map(fn (RentalExtension $e) => [
                'previous_return_at' => $e->getAttribute('previous_return_at')?->toIso8601String(), 'new_return_at' => $e->getAttribute('new_return_at')?->toIso8601String(),
                'previous_total' => $e->getAttribute('previous_total'), 'new_total' => $e->getAttribute('new_total'), 'kept_previous_price' => $e->getAttribute('kept_previous_price'),
            ]),
            'swaps' => $swaps->map(fn (RentalVehicleSwap $s) => [
                'from' => $vehicles[$s->getAttribute('from_vehicle_id')] ?? '-', 'to' => $vehicles[$s->getAttribute('to_vehicle_id')] ?? '-',
                'from_km' => $s->getAttribute('from_km'), 'to_km' => $s->getAttribute('to_km'), 'reason' => $s->getAttribute('reason'),
                'created_at' => $s->getAttribute('created_at')?->toIso8601String(),
            ]),
            'adjustments' => RentalAdjustment::query()->where('contract_id', $c->id)->orderBy('id')->get()->map(fn (RentalAdjustment $a) => [
                'kind' => AdjustmentKind::from((string) $a->getRawOriginal('kind'))->label(), 'amount' => (int) $a->getAttribute('amount'), 'reason' => $a->getAttribute('reason'),
            ]),
            'options' => [
                'swapVehicles' => $active && $user->can('swap', $c) ? array_values(array_filter($this->fleet->rentable($c->branch_id), fn (array $v) => $v['value'] !== (string) $c->vehicle_id)) : [],
                'returnStatuses' => $active ? $this->fleet->returnStatuses() : [],
                'adjustmentKinds' => AdjustmentKind::options(),
            ],
            'maxAdjustmentBp' => $capacity->maxDiscountBp($user),
            'history' => $history,
            'decimals' => $this->extras->decimals(),
            'can' => [
                'check_out' => $c->status === ContractStatus::Open && $user->can('checkOut', $c),
                'cancel' => $c->status === ContractStatus::Open && $user->can('cancel', $c),
                'extend' => $active && $user->can('extend', $c),
                'swap' => $active && $user->can('swap', $c),
                'check_in' => $active && $user->can('checkIn', $c),
                'close' => $returned && $user->can('close', $c),
                'approve' => $returned && $user->can('approve', $c),
            ],
        ]);
    }

    /** RF-03: página da entrega. */
    public function checkOut(RentalContract $contract, CustomerEligibility $eligibility): Response
    {
        Gate::authorize('checkOut', $contract);
        abort_unless($contract->status === ContractStatus::Open, 409, 'Este contrato já não está aberto.');
        $c = $contract;
        $profile = $this->customers->profile($c->customer_id);
        $labels = $this->catalog->labels([$c->reserved_category_id], $c->model_id !== null ? [$c->model_id] : [], []);
        $vehicles = $this->fleet->rentable($c->branch_id);

        return Inertia::render('rentals/check-out', [
            'contract' => [
                'id' => $c->id, 'number' => $c->number, 'reservation_id' => $c->reservation_id, 'walk_in' => $c->reservation_id === null,
                'customer' => $profile === null ? null : ['id' => $profile['id'], 'name' => $profile['name']],
                'driver_id' => $c->driver_id !== null ? (string) $c->driver_id : '', 'vehicle_id' => $c->vehicle_id !== null ? (string) $c->vehicle_id : '',
                'reserved_category_id' => (string) $c->reserved_category_id, 'reserved_category' => $labels['categories'][$c->reserved_category_id] ?? '-',
                'reserved_model_id' => $c->reservation_id !== null && $c->model_id !== null ? (string) $c->model_id : '',
                'reserved_model' => $c->model_id !== null ? ($labels['models'][$c->model_id] ?? null) : null,
                'expected_return_local' => self::local($c->expected_return_at), 'currency' => $c->currency,
                'deposit_amount' => $c->reservation_id !== null ? $c->deposit_amount : null, 'quote' => $c->quote,
            ],
            'drivers' => $profile['drivers'] ?? [],
            'eligibility' => $profile !== null ? $eligibility->forIds($c->customer_id, $c->driver_id) : null,
            'vehicles' => $vehicles,
            'checklist' => RentalChecklistItem::query()->active()->get(['id', 'name'])->map(fn (RentalChecklistItem $i) => ['value' => (string) $i->id, 'label' => $i->name])->values(),
            'damageOptions' => self::damageOptions(),
            'depositMethods' => DepositMethod::options(),
            // Pagamentos Y10 / CA-09: só totais, em todas as delegações; não bloqueia.
            'customerBalance' => request()->user()?->hasPermissionTo(Permission::PaymentsView->value) === true ? app(CustomerBalance::class)->handle($c->customer_id) : null,
            'decimals' => $this->extras->decimals(),
        ]);
    }

    /** RF-07: página da devolução. */
    public function checkIn(Request $request, RentalContract $contract, BranchAccess $access): Response
    {
        Gate::authorize('checkIn', $contract);
        abort_unless($contract->status === ContractStatus::Active, 409, 'Este contrato não está em curso.');
        /** @var User $user */
        $user = $request->user();
        $c = $contract;
        $settings = BranchRentalSettings::forBranch($c->return_branch_id);
        $default = $settings->default_return_status_id ?? $this->fleet->statusIdByCode('preparation');
        $items = RentalChecklistItem::query()->active()->get(['id', 'name', 'reference_amount', 'currency']);
        $out = $c->checklist()->where('stage', 'out')->pluck('present', 'item_id');

        return Inertia::render('rentals/check-in', [
            'contract' => [
                'id' => $c->id, 'number' => $c->number, 'vehicle' => $c->vehicle_id !== null ? ($this->fleet->labels([(int) $c->vehicle_id])[$c->vehicle_id] ?? '-') : '-',
                'checked_out_at' => $c->checked_out_at?->toIso8601String(), 'expected_return_at' => $c->expected_return_at->toIso8601String(),
                'out_km' => $c->out_km, 'out_fuel' => $c->out_fuel, 'return_branch_id' => (string) $c->return_branch_id, 'currency' => $c->currency,
                'prices_include_tax' => (bool) ($c->quote['rate_plan']['prices_include_tax'] ?? true),
                'existing_damages' => $c->damages()->withoutGlobalScopes()->where('stage', 'out')->get()->map(fn (RentalDamage $d) => "{$d->zone->label()}: {$d->type->label()}")->values(),
            ],
            'returnBranches' => $access->selectableBranches($user)->map(fn (Branch $b) => ['value' => (string) $b->id, 'label' => $b->name])->values(),
            'statuses' => $this->fleet->returnStatuses(),
            'defaultStatusId' => $default !== null ? (string) $default : '',
            // C27: referência só na moeda do contrato (noutra moeda o item fica por avaliar).
            'checklist' => $items->map(fn (RentalChecklistItem $i) => [
                'value' => (string) $i->id, 'label' => $i->name, 'out_present' => $out[$i->id] ?? null,
                'reference_amount' => $i->currency === $c->currency ? $i->reference_amount : null,
            ])->values(),
            'damageOptions' => self::damageOptions(),
            'decimals' => $this->extras->decimals(),
            // C25: recuar a hora de devolução além da tolerância pede aprovação e motivo.
            'graceMinutes' => $this->settle->graceMinutes($c->branch_id),
            'canBackdate' => $user->hasPermissionTo(Permission::RentalsApprove->value),
        ]);
    }

    /** RF-12 / C13: documento para impressão. */
    public function print(RentalContract $contract): Response
    {
        Gate::authorize('view', $contract);
        $c = $contract->load(['branch:id,name,code', 'returnBranch:id,name']);
        $profile = $this->customers->profile($c->customer_id);
        $additional = $c->additionalDrivers()->pluck('driver_id')->map(fn ($id) => (int) $id)->all();
        $drivers = $this->customers->driverNames(array_values(array_filter([$c->driver_id, ...$additional])));

        return Inertia::render('rentals/print', [
            'contract' => [
                'number' => $c->number, 'status_label' => $c->status->label(), 'branch' => $c->branch->name, 'return_branch' => $c->returnBranch->name,
                'customer' => $profile['name'] ?? '-', 'driver' => $c->driver_id !== null ? ($drivers[$c->driver_id] ?? '-') : '-',
                'additional_drivers' => array_values(array_map(fn (int $id) => $drivers[$id] ?? '-', $additional)),
                'vehicle' => $c->vehicle_id !== null ? ($this->fleet->labels([(int) $c->vehicle_id])[$c->vehicle_id] ?? '-') : '-',
                'checked_out_at' => $c->checked_out_at?->toIso8601String(), 'expected_return_at' => $c->expected_return_at->toIso8601String(),
                'checked_in_at' => $c->checked_in_at?->toIso8601String(), 'out_km' => $c->out_km, 'out_fuel' => $c->out_fuel, 'in_km' => $c->in_km, 'in_fuel' => $c->in_fuel,
                'currency' => $c->currency, 'lines' => $c->settlement['lines'] ?? $c->quote['lines'] ?? [],
                'tax_total' => $c->settlement['tax_total'] ?? $c->quote['tax_total'] ?? 0, 'total' => $c->total ?? $c->quote['total'] ?? 0,
                'deposit_amount' => $c->deposit_amount, 'deposit_method' => $c->deposit_method?->label(),
                'mileage' => $c->quote['mileage'] ?? null,
            ],
            'terms' => RentalSettings::current()->terms_text,
            'decimals' => $this->extras->decimals(),
        ]);
    }

    /**
     * @return array{zones: list<array{value: string, label: string}>, types: list<array{value: string, label: string}>, severities: list<array{value: string, label: string}>}
     */
    private static function damageOptions(): array
    {
        return ['zones' => DamageZone::options(), 'types' => DamageType::options(), 'severities' => DamageSeverity::options()];
    }

    private static function local(CarbonInterface $date): string
    {
        return $date->copy()->setTimezone(self::TZ)->format('Y-m-d\TH:i');
    }

    /**
     * @param  list<string>  $warnings
     */
    public static function toast(string $message, array $warnings = []): void
    {
        Inertia::flash('toast', $warnings === []
            ? ['type' => 'success', 'message' => $message]
            : ['type' => 'warning', 'message' => $message.' Avisos: '.implode(' ', $warnings)]);
    }
}

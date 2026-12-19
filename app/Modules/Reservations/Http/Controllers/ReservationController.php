<?php

namespace App\Modules\Reservations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\Domain\Models\AuditEntry;
use App\Modules\Customers\Application\Actions\CustomerDirectory;
use App\Modules\Customers\Application\Actions\CustomerEligibility;
use App\Modules\Fleet\Application\Actions\ReservableFleet;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Payments\Application\Actions\DocumentBalance;
use App\Modules\Pricing\Application\Actions\BranchExtras;
use App\Modules\Reservations\Application\Actions\CancelReservation;
use App\Modules\Reservations\Application\Actions\SaveReservation;
use App\Modules\Reservations\Application\ReservationGuard;
use App\Modules\Reservations\Application\ReservationPricing;
use App\Modules\Reservations\Application\ReservationRules;
use App\Modules\Reservations\Domain\Enums\ReservationStatus;
use App\Modules\Reservations\Domain\Models\BranchReservationSettings;
use App\Modules\Reservations\Domain\Models\Reservation;
use App\Modules\Reservations\Domain\Models\ReservationDiscountLimit;
use App\Modules\Reservations\Http\Requests\ReservationRequest;
use App\Modules\Shared\Http\ListQuery;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ReservationController extends Controller
{
    use ResolvesReservationBranch;

    private const string TZ = 'Africa/Luanda';

    public function __construct(
        private readonly ReservableFleet $fleet,
        private readonly CustomerDirectory $customers,
        private readonly BranchExtras $extras,
    ) {}

    public function index(Request $request, BranchAccess $access): Response
    {
        Gate::authorize('viewAny', Reservation::class);
        /** @var User $user */
        $user = $request->user();

        $list = ListQuery::fromRequest($request, ['pickup_at', 'number', 'created_at'], 'pickup_at', 'desc');
        $branchIds = $access->branchIdsFor($user);
        $filters = [
            'branch' => $request->string('branch')->toString(),
            'status' => ReservationStatus::tryFrom($request->string('status')->toString())->value ?? '',
            'from' => self::date($request->string('from')->toString()),
            'to' => self::date($request->string('to')->toString()),
        ];

        $customerIds = $list->search !== '' ? $this->customers->idsMatching($branchIds, $list->search) : [];

        $page = Reservation::query()->with('branch:id,code,name')
            ->select(['id', 'branch_id', 'number', 'status', 'customer_id', 'category_id', 'pickup_at', 'return_at', 'total', 'currency', 'hold_expires_at'])
            ->when($filters['branch'] !== '', fn (Builder $q) => $q->where('branch_id', (int) $filters['branch']))
            ->when($filters['status'] !== '', fn (Builder $q) => $q->where('status', $filters['status']))
            ->when($filters['from'] !== '', fn (Builder $q) => $q->where('pickup_at', '>=', CarbonImmutable::parse($filters['from'], self::TZ)->utc()))
            ->when($filters['to'] !== '', fn (Builder $q) => $q->where('pickup_at', '<', CarbonImmutable::parse($filters['to'], self::TZ)->addDay()->utc()))
            ->when($list->search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('number', 'like', addcslashes(mb_strtoupper($list->search), '%_\\').'%') // prefixo: usa o índice único
                ->when($customerIds !== [], fn (Builder $c) => $c->orWhereIn('customer_id', $customerIds))))
            ->orderBy($list->sort, $list->direction)->orderByDesc('id')
            ->paginate($list->perPage)->withQueryString();

        $items = collect($page->items());
        $names = $this->customers->handle(array_values(array_map('intval', $items->pluck('customer_id')->unique()->all())));
        $labels = $this->fleet->labels(array_values(array_map('intval', $items->pluck('category_id')->unique()->all())), [], []);

        return Inertia::render('reservations/index', [
            'reservations' => $page->through(fn (Reservation $r) => [
                'id' => $r->id, 'number' => $r->number, 'status' => $r->status->value, 'status_label' => $r->status->label(),
                'customer' => $names[$r->customer_id]['name'] ?? '-', 'category' => $labels['categories'][$r->category_id] ?? '-',
                'branch' => $r->branch->name, 'pickup_at' => $r->pickup_at->toIso8601String(), 'return_at' => $r->return_at->toIso8601String(),
                'total' => $r->total, 'currency' => $r->currency, 'pending_expired' => $r->status === ReservationStatus::Pending && ! $r->isActive(),
            ]),
            'filters' => [...$list->toArray(), ...$filters],
            'options' => [
                'branches' => $access->selectableBranches($user)->map(fn (Branch $b) => ['value' => (string) $b->id, 'label' => $b->name])->values(),
                'statuses' => ReservationStatus::options(),
            ],
            'decimals' => $this->extras->decimals(),
            'can' => ['create' => $user->can('create', Reservation::class)],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Reservation::class);
        [$branchId, $branches] = $this->branchContext($request);

        return Inertia::render('reservations/form', [
            'reservation' => null,
            ...$this->formOptions($request->user(), $branchId, $branches),
        ]);
    }

    public function store(ReservationRequest $request, SaveReservation $save): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('createInBranch', [Reservation::class, (int) $request->validated('branch_id')]), 403);

        [$reservation, $warnings] = $save->handle($request->validated(), $user, null, $request->boolean('confirm'));
        self::toast($reservation->status === ReservationStatus::Confirmed ? "Reserva {$reservation->number} confirmada." : "Reserva {$reservation->number} registada como pendente.", $warnings);

        return to_route('reservations.show', $reservation);
    }

    public function show(Request $request, Reservation $reservation, CancelReservation $cancel, CustomerEligibility $eligibility): Response
    {
        Gate::authorize('view', $reservation);
        /** @var User $user */
        $user = $request->user();
        $reservation->load(['branch:id,code,name', 'returnBranch:id,name', 'creator:id,name']);
        $r = $reservation;

        $profile = $this->customers->profile($r->customer_id);
        $labels = $this->fleet->labels([$r->category_id], $r->model_id !== null ? [$r->model_id] : [], $r->vehicle_id !== null ? [$r->vehicle_id] : []);
        $drivers = $r->driver_id !== null ? $this->customers->driverNames([$r->driver_id]) : [];
        $open = $r->isActive();

        $history = AuditEntry::query()->with('causer')->where('subject_type', $r->getMorphClass())->where('subject_id', $r->id)
            ->orderByDesc('id')->limit(50)->get()
            ->map(fn (AuditEntry $a) => [
                'id' => $a->id, 'event' => $a->event, 'description' => $a->description,
                'causer' => $a->causer?->getAttribute('name'), 'created_at' => $a->created_at?->toIso8601String(),
                'changes' => array_keys((array) ($a->attribute_changes?->toArray()['attributes'] ?? [])),
            ]);

        $vehicles = [];
        if ($open && $user->can('update', $r)) {
            $vehicles = array_values(array_filter($this->fleet->options($r->branch_id)['vehicles'],
                fn (array $v) => $v['category_id'] === (string) $r->category_id && ($r->model_id === null || $v['model_id'] === (string) $r->model_id)));
        }

        return Inertia::render('reservations/show', [
            'reservation' => [
                'id' => $r->id, 'number' => $r->number, 'status' => $r->status->value, 'status_label' => $r->status->label(),
                'is_open' => $open, 'pending_expired' => $r->status === ReservationStatus::Pending && ! $open,
                'branch' => $r->branch->name, 'return_branch' => $r->returnBranch->name, 'one_way' => $r->return_branch_id !== $r->branch_id,
                'customer' => $profile === null ? null : ['id' => $profile['id'], 'name' => $profile['name'], 'email' => $profile['email']],
                'driver' => $r->driver_id !== null ? ($drivers[$r->driver_id] ?? '-') : null,
                'category' => $labels['categories'][$r->category_id] ?? '-',
                'model' => $r->model_id !== null ? ($labels['models'][$r->model_id] ?? '-') : null,
                'vehicle_id' => $r->vehicle_id, 'vehicle' => $r->vehicle_id !== null ? ($labels['vehicles'][$r->vehicle_id] ?? '-') : null,
                'pickup_at' => $r->pickup_at->toIso8601String(), 'return_at' => $r->return_at->toIso8601String(),
                'blocks_until' => $r->blocks_until->toIso8601String(), 'hold_expires_at' => $r->hold_expires_at?->toIso8601String(),
                'manual_discount_bp' => $r->manual_discount_bp, 'discount_reason' => $r->discount_reason,
                'requires_prepayment' => $r->requires_prepayment, 'notes' => $r->notes,
                'currency' => $r->currency, 'quote' => $r->quote, 'quoted_at' => $r->quoted_at->toIso8601String(),
                'confirmed_at' => $r->confirmed_at?->toIso8601String(), 'cancelled_at' => $r->cancelled_at?->toIso8601String(),
                'cancel_reason' => $r->cancel_reason, 'expired' => $r->expired, 'no_show_at' => $r->no_show_at?->toIso8601String(),
                'penalty_amount' => $r->penalty_amount, 'penalty_currency' => $r->penalty_currency,
                'created_by' => $r->creator->name, 'created_at' => $r->created_at?->toIso8601String(),
            ],
            'eligibility' => $open && $profile !== null ? $eligibility->forIds($r->customer_id, $r->driver_id) : null,
            'cancelPenalty' => $open ? $cancel->preview($r) : null,
            'vehicles' => $vehicles,
            'history' => $history,
            // Pagamentos Y4: pré-pagamento e penalização (só para quem vê pagamentos).
            'payments' => $user->hasPermissionTo(Permission::PaymentsView->value) ? ['accounts' => app(DocumentBalance::class)->forReservation($r->id)] : null,
            'decimals' => $this->extras->decimals(),
            'can' => [
                'update' => $open && $user->can('update', $r),
                'confirm' => $open && $r->status === ReservationStatus::Pending && $user->can('update', $r),
                'cancel' => $open && $user->can('cancel', $r),
                'no_show' => $r->status === ReservationStatus::Confirmed && $user->can('cancel', $r),
                // Contratos (RF-01): permissão e delegação; a Action de Rentals valida o resto.
                'open_rental' => $r->status === ReservationStatus::Confirmed && $user->hasPermissionTo(Permission::RentalsCreate->value)
                    && app(BranchAccess::class)->canAccess($user, $r->branch_id),
            ],
        ]);
    }

    public function edit(Request $request, Reservation $reservation): Response
    {
        Gate::authorize('update', $reservation);
        abort_unless($reservation->isActive(), 409, 'Esta reserva já não pode ser alterada.');
        $r = $reservation;
        $profile = $this->customers->profile($r->customer_id);
        $local = fn (CarbonInterface $d) => $d->copy()->setTimezone(self::TZ)->format('Y-m-d\TH:i');

        return Inertia::render('reservations/form', [
            'reservation' => [
                'id' => $r->id, 'number' => $r->number, 'status' => $r->status->value, 'branch_id' => (string) $r->branch_id,
                'customer' => $profile === null ? null : ['id' => $profile['id'], 'name' => $profile['name']],
                'driver_id' => $r->driver_id !== null ? (string) $r->driver_id : '', 'return_branch_id' => (string) $r->return_branch_id,
                'category_id' => (string) $r->category_id, 'model_id' => $r->model_id !== null ? (string) $r->model_id : '',
                'vehicle_id' => $r->vehicle_id !== null ? (string) $r->vehicle_id : '',
                'pickup_at' => $local($r->pickup_at), 'return_at' => $local($r->return_at),
                'extras' => (object) $r->extras, 'manual_discount_bp' => $r->manual_discount_bp, 'discount_reason' => $r->discount_reason ?? '',
                'requires_prepayment' => $r->requires_prepayment, 'notes' => $r->notes ?? '',
            ],
            ...$this->formOptions($request->user(), $r->branch_id, [['value' => (string) $r->branch_id, 'label' => $r->branch->name]]),
        ]);
    }

    public function update(ReservationRequest $request, Reservation $reservation, SaveReservation $save): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$reservation, $warnings] = $save->handle($request->validated(), $user, $reservation);
        self::toast("Reserva {$reservation->number} actualizada.", $warnings);

        return to_route('reservations.show', $reservation);
    }

    /**
     * RF-02: disponibilidade e cotação sem gravar (mesmas regras, sem bloqueio).
     */
    public function check(ReservationRequest $request, ReservationGuard $guard, ReservationPricing $pricing, ReservationRules $rules): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();
        $reservation = null;
        if ($request->filled('reservation_id')) {
            $reservation = Reservation::query()->find($request->integer('reservation_id'));
            abort_unless($reservation !== null && $user->can('update', $reservation), 403);
        }
        $branchId = $reservation->branch_id ?? (int) ($data['branch_id'] ?? 0);
        abort_unless($reservation !== null || $user->can('createInBranch', [Reservation::class, $branchId]), 403);
        $customerId = $reservation->customer_id ?? (int) ($data['customer_id'] ?? 0);

        $settings = BranchReservationSettings::forBranch($branchId);
        $pickup = CarbonImmutable::parse($data['pickup_at'], self::TZ)->utc();
        $return = CarbonImmutable::parse($data['return_at'], self::TZ)->utc();
        $target = [
            'branch_id' => $branchId, 'category_id' => (int) $data['category_id'],
            'model_id' => isset($data['model_id']) ? (int) $data['model_id'] : null,
            'vehicle_id' => isset($data['vehicle_id']) ? (int) $data['vehicle_id'] : null,
        ];

        $errors = [];
        $warnings = [];
        $quote = null;
        try {
            if ($reservation === null || ! $pickup->equalTo($reservation->pickup_at)) {
                $rules->assertTiming($settings, $pickup, $return);
            }
            $warnings = $rules->assertCustomer($branchId, $customerId, isset($data['driver_id']) ? (int) $data['driver_id'] : null, false);
            if ((int) $data['manual_discount_bp'] > 0 && (int) $data['manual_discount_bp'] !== $reservation?->manual_discount_bp) {
                $rules->assertDiscount($user, (int) $data['manual_discount_bp']);
            }
        } catch (ValidationException $e) {
            $errors = array_map(fn (array $m) => $m[0], $e->errors());
        }

        $problem = $guard->problem($target, $pickup, $return->copy()->addMinutes($settings->buffer_minutes), $reservation?->id);
        if ($problem !== null) {
            $errors[$problem[0]] = $problem[1];
        }

        try {
            $quote = $pricing->quote([...$target, 'customer_id' => $customerId, 'pickup_at' => $pickup, 'return_at' => $return,
                'extras' => $data['extras'] ?? [], 'manual_discount_bp' => (int) $data['manual_discount_bp']]);
        } catch (ValidationException $e) {
            $errors += array_map(fn (array $m) => $m[0], $e->errors());
        }

        if ((int) $data['return_branch_id'] !== $branchId && $settings->one_way_extra_id !== null
            && ! array_key_exists($settings->one_way_extra_id, $data['extras'] ?? [])) {
            $warnings[] = 'Devolução noutra delegação sem o extra correspondente.';
        }

        return response()->json(['available' => $problem === null, 'errors' => $errors, 'warnings' => $warnings, 'quote' => $quote]);
    }

    /** Condutores e elegibilidade do cliente escolhido no formulário. */
    public function customer(Request $request, int $customer, CustomerEligibility $eligibility, BranchAccess $access): JsonResponse
    {
        Gate::authorize('create', Reservation::class);
        /** @var User $user */
        $user = $request->user();
        $profile = $this->customers->profile($customer);
        abort_if($profile === null || ! $access->canAccess($user, $profile['branch_id']), 404);

        return response()->json([
            'id' => $profile['id'], 'name' => $profile['name'], 'branch_id' => $profile['branch_id'], 'status' => $profile['status'],
            'drivers' => $profile['drivers'], 'eligibility' => $eligibility->forIds($customer),
        ]);
    }

    /**
     * @param  list<array{value: string, label: string}>  $branches
     * @return array<string, mixed>
     */
    private function formOptions(?User $user, int $branchId, array $branches): array
    {
        $settings = BranchReservationSettings::forBranch($branchId);

        return [
            'branchId' => (string) $branchId,
            'branches' => $branches,
            'returnBranches' => Branch::query()->active()->orderBy('name')->get(['id', 'name'])
                ->map(fn (Branch $b) => ['value' => (string) $b->id, 'label' => $b->name])->values(),
            'fleet' => $branchId > 0 ? $this->fleet->options($branchId) : ['categories' => [], 'models' => [], 'vehicles' => []],
            'extras' => $branchId > 0 ? $this->extras->handle($branchId) : [],
            'decimals' => $this->extras->decimals(),
            'settings' => [
                'requires_prepayment_default' => $settings->requires_prepayment_default,
                'one_way_extra_id' => $settings->one_way_extra_id,
                'buffer_minutes' => $settings->buffer_minutes,
                'pending_hold_minutes' => $settings->pending_hold_minutes,
            ],
            'maxDiscountBp' => ReservationDiscountLimit::maxFor($user?->role()?->value),
        ];
    }

    /**
     * @param  list<string>  $warnings
     */
    private static function toast(string $message, array $warnings): void
    {
        Inertia::flash('toast', $warnings === []
            ? ['type' => 'success', 'message' => $message]
            : ['type' => 'warning', 'message' => $message.' Avisos: '.implode(' ', $warnings)]);
    }

    /** Data AAAA-MM-DD válida (datas impossíveis são ignoradas, em vez de darem erro 500). */
    public static function date(string $value): string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return '';
        }

        return $value;
    }
}

<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Customers\Application\Actions\CustomerDirectory;
use App\Modules\Identity\Application\ActiveBranch;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Payments\Application\Actions\RecordEntry;
use App\Modules\Payments\Application\Actions\RecordReservationPayment;
use App\Modules\Payments\Application\Actions\VoidEntry;
use App\Modules\Payments\Domain\Enums\EntryStatus;
use App\Modules\Payments\Domain\Enums\EntryType;
use App\Modules\Payments\Domain\Enums\PaymentMethod;
use App\Modules\Payments\Domain\Models\PaymentAccount;
use App\Modules\Payments\Domain\Models\PaymentEntry;
use App\Modules\Payments\Http\Requests\EntryRequest;
use App\Modules\Payments\Http\Requests\VoidEntryRequest;
use App\Modules\Payments\Policies\PaymentAccountPolicy;
use App\Modules\Pricing\Application\Actions\BranchExtras;
use App\Modules\Reservations\Application\Actions\ReservationForPayment;
use App\Modules\Shared\Http\ListQuery;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Spec Pagamentos §8. Regras nas Actions; autorização na PaymentAccountPolicy. */
class PaymentController extends Controller
{
    public function __construct(
        private readonly BranchAccess $access,
        private readonly CustomerDirectory $customers,
        private readonly BranchExtras $extras,
        private readonly PaymentAccountPolicy $policy,
    ) {}

    /** RF-10 / CA-12: movimentos de um dia numa delegação, com totais por forma e moeda. */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', PaymentAccount::class);
        $user = self::user($request);
        [$branchId, $branches] = $this->branchContext($request);

        $day = CarbonImmutable::createFromFormat('Y-m-d', $request->string('date')->toString() ?: now('Africa/Luanda')->toDateString(), 'Africa/Luanda')
            ?: CarbonImmutable::now('Africa/Luanda');
        $from = $day->startOfDay()->utc();
        $to = $day->endOfDay()->utc();
        $filters = [
            'date' => $day->toDateString(),
            'method' => PaymentMethod::tryFrom($request->string('method')->toString())->value ?? '',
            'type' => EntryType::tryFrom($request->string('type')->toString())->value ?? '',
            'user' => $request->integer('user') > 0 ? (string) $request->integer('user') : '',
        ];

        $base = fn () => PaymentEntry::query()->where('branch_id', $branchId)->whereBetween('received_at', [$from, $to])
            ->when($filters['method'] !== '', fn (Builder $q) => $q->where('method', $filters['method']))
            ->when($filters['type'] !== '', fn (Builder $q) => $q->where('type', $filters['type']))
            ->when($filters['user'] !== '', fn (Builder $q) => $q->where('created_by', (int) $filters['user']));

        $list = ListQuery::fromRequest($request, ['received_at', 'number', 'amount'], 'received_at', 'desc');
        $page = $base()->with(['creator:id,name', 'account:id,number,kind'])
            ->when($list->search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('number', 'like', addcslashes(mb_strtoupper($list->search), '%_\\').'%')
                ->orWhere('reference', 'like', '%'.addcslashes($list->search, '%_\\').'%')))
            ->orderBy($list->sort, $list->direction)->orderByDesc('id')->paginate($list->perPage)->withQueryString();

        $names = $this->customers->handle(array_values(array_map('intval', collect($page->items())->pluck('customer_id')->unique()->all())));

        $totals = $base()->where('status', EntryStatus::Valid)->whereNotNull('method')
            ->select(['method', 'currency', DB::raw("sum(case when type in ('payment','deposit_in') then amount else 0 end) as received"),
                DB::raw("sum(case when type in ('refund','deposit_out') then amount else 0 end) as paid_out")])
            ->groupBy('method', 'currency')->orderBy('currency')->orderBy('method')->toBase()->get()
            ->map(fn ($r) => [
                'method' => PaymentMethod::from($r->method)->label(), 'currency' => $r->currency,
                'received' => (int) $r->received, 'paid_out' => (int) $r->paid_out, 'net' => (int) $r->received - (int) $r->paid_out,
            ])->values();

        $userIds = PaymentEntry::query()->where('branch_id', $branchId)->whereBetween('received_at', [$from, $to])->distinct()->pluck('created_by');
        $users = User::query()->whereIn('id', $userIds)->orderBy('name')->get(['id', 'name'])
            ->map(fn (User $u) => ['value' => (string) $u->id, 'label' => $u->name])->values();

        return Inertia::render('payments/index', [
            'entries' => $page->through(fn (PaymentEntry $e) => [
                ...$this->entryRow($e), 'customer' => $names[$e->customer_id]['name'] ?? '-',
                'document' => $e->account->number, 'account_id' => $e->account_id,
            ]),
            'totals' => $totals,
            'filters' => [...$list->toArray(), ...$filters, 'branch' => (string) $branchId],
            'options' => ['branches' => $branches, 'methods' => PaymentMethod::options(), 'types' => EntryType::options(), 'users' => $users],
            'decimals' => $this->extras->decimals(),
        ]);
    }

    /** RF-11: documentos terminados com saldo em dívida. */
    public function debts(Request $request): Response
    {
        Gate::authorize('viewAny', PaymentAccount::class);
        $user = self::user($request);
        $list = ListQuery::fromRequest($request, ['balance', 'updated_at', 'number'], 'updated_at', 'desc');
        $branch = $request->integer('branch');

        $customerIds = $list->search !== '' ? $this->customers->idsMatching($this->access->branchIdsFor($user), $list->search) : [];
        $page = PaymentAccount::query()->with(['branch:id,name'])->where('final', true)->where('balance', '>', 0)
            ->when($branch > 0, fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('branch_id', $branch)->orWhere('return_branch_id', $branch)))
            ->when($list->search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('number', 'like', addcslashes(mb_strtoupper($list->search), '%_\\').'%')
                ->when($customerIds !== [], fn (Builder $c) => $c->orWhereIn('customer_id', $customerIds))))
            ->orderBy($list->sort, $list->direction)->orderByDesc('id')->paginate($list->perPage)->withQueryString();

        $names = $this->customers->handle(array_values(array_map('intval', collect($page->items())->pluck('customer_id')->unique()->all())));

        return Inertia::render('payments/debts', [
            'accounts' => $page->through(fn (PaymentAccount $a) => [
                ...$a->summary(), 'branch' => $a->branch->name, 'customer' => $names[$a->customer_id]['name'] ?? '-',
                'updated_at' => $a->updated_at?->toIso8601String(),
            ]),
            'filters' => [...$list->toArray(), 'branch' => $branch > 0 ? (string) $branch : ''],
            'options' => ['branches' => $this->access->selectableBranches($user)->map(fn (Branch $b) => ['value' => (string) $b->id, 'label' => $b->name])->values()],
            'decimals' => $this->extras->decimals(),
        ]);
    }

    /** RF-08: conta de um documento, com movimentos e acções. */
    public function show(Request $request, PaymentAccount $account): Response
    {
        Gate::authorize('view', $account);
        $user = self::user($request);

        return Inertia::render('payments/account', [
            'account' => $this->accountProps($account),
            'reservation' => null,
            ...$this->formProps($user, $account),
        ]);
    }

    /** Y4: pré-pagamento ou penalização de uma reserva (com ou sem conta). */
    public function reservation(Request $request, int $reservation, ReservationForPayment $reservations): Response|RedirectResponse
    {
        Gate::authorize('viewAny', PaymentAccount::class);
        $user = self::user($request);
        $r = $reservations->handle($reservation) ?? abort(404);

        $accounts = PaymentAccount::query()->where('reservation_id', $r['id'])->orderBy('id')->get();
        $contract = $accounts->firstWhere('contract_id', '!=', null);
        if ($contract !== null) {
            return to_route('payments.accounts.show', $contract);
        }
        $account = $accounts->first(fn (PaymentAccount $a) => $a->balance > 0) ?? $accounts->first();

        return Inertia::render('payments/account', [
            'account' => $account === null ? null : $this->accountProps($account),
            'otherAccounts' => $accounts->reject(fn (PaymentAccount $a) => $a->id === $account?->id)->map(fn (PaymentAccount $a) => $a->summary())->values(),
            'reservation' => [
                'id' => $r['id'], 'number' => $r['number'], 'status_label' => $r['status_label'], 'confirmed' => $r['status'] === 'confirmed',
                'currency' => $r['currency'], 'total' => $r['total'], 'requires_prepayment' => $r['requires_prepayment'],
                'penalty_amount' => $r['penalty_amount'], 'penalty_currency' => $r['penalty_currency'],
                'customer' => $this->customers->handle([$r['customer_id']])[$r['customer_id']]['name'] ?? '-',
            ],
            ...($account !== null ? $this->formProps($user, $account) : [
                'branches' => $this->access->canAccess($user, $r['branch_id']) ? [['value' => (string) $r['branch_id'], 'label' => (string) Branch::query()->whereKey($r['branch_id'])->value('name')]] : [],
                'methods' => self::methods(), 'types' => [],
                'can' => ['create' => $this->policy->createInBranch($user, $r['branch_id']), 'refund' => false, 'void' => false],
            ]),
        ]);
    }

    public function store(EntryRequest $request, PaymentAccount $account, RecordEntry $record): RedirectResponse
    {
        $user = self::user($request);
        $data = $request->entry();
        Gate::authorize($data['type'] === EntryType::Refund->value ? 'refund' : 'create', $account);

        $entry = $record->handle($account, [...$data, 'branch_id' => $this->entryBranch($request, $user, $account)], $user);
        self::toast("Movimento {$entry->number} registado.");

        return back();
    }

    public function storeReservation(EntryRequest $request, int $reservation, ReservationForPayment $reservations, RecordReservationPayment $record): RedirectResponse
    {
        $user = self::user($request);
        $r = $reservations->handle($reservation) ?? abort(404);
        abort_unless($this->policy->createInBranch($user, $r['branch_id']), 403);

        $entry = $record->handle($r['id'], [...$request->entry(), 'branch_id' => $r['branch_id']], $user);
        self::toast("Movimento {$entry->number} registado.");

        return back();
    }

    public function void(VoidEntryRequest $request, PaymentEntry $entry, VoidEntry $void): RedirectResponse
    {
        Gate::authorize('void', $entry->account);
        $e = $void->handle($entry, (string) $request->validated('reason'), self::user($request));
        self::toast("Movimento {$e->number} anulado.");

        return back();
    }

    /** RF-09 / RN-10 / CA-11: comprovativo interno, não fiscal. */
    public function print(PaymentEntry $entry): Response
    {
        Gate::authorize('view', $entry->account);
        $e = $entry->load(['branch:id,name,code', 'creator:id,name']);

        return Inertia::render('payments/receipt', [
            'entry' => [
                ...$this->entryRow($e), 'branch' => $e->branch->name, 'document' => $e->account->number, 'document_kind' => $e->account->kind->label(),
                'customer' => $this->customers->handle([$e->customer_id])[$e->customer_id]['name'] ?? '-',
                'notes' => $e->notes, 'void_reason' => $e->void_reason,
                'balance' => $e->account->balance, 'deposit_held' => $e->account->deposit_held,
            ],
            'decimals' => $this->extras->decimals(),
        ]);
    }

    /** @return array<string, mixed> */
    private function accountProps(PaymentAccount $a): array
    {
        $entries = $a->entries()->with(['creator:id,name', 'voider:id,name'])->orderByDesc('received_at')->orderByDesc('id')->limit(200)->get();

        return [
            ...$a->summary(), 'branch' => $a->branch->name, 'return_branch' => $a->returnBranch?->name,
            'customer' => $this->customers->handle([$a->customer_id])[$a->customer_id]['name'] ?? '-',
            'entries' => $entries->map(fn (PaymentEntry $e) => [...$this->entryRow($e), 'notes' => $e->notes, 'voided_by' => $e->voider?->name, 'void_reason' => $e->void_reason,
                'voidable' => $e->status === EntryStatus::Valid && $e->created_at?->setTimezone('Africa/Luanda')->toDateString() === now('Africa/Luanda')->toDateString()])->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function formProps(User $user, PaymentAccount $a): array
    {
        $branches = Branch::query()->whereIn('id', $this->policy->branches($user, $a))->orderBy('name')->get(['id', 'name'])
            ->map(fn (Branch $b) => ['value' => (string) $b->id, 'label' => $b->name])->values();
        $types = [EntryType::Payment];
        if ($a->deposit_held > 0) {
            array_push($types, EntryType::DepositOut, EntryType::DepositApplied);
        }
        if ($a->credit() > 0 && $this->policy->refund($user, $a)) {
            $types[] = EntryType::Refund;
        }

        return [
            'branches' => $branches, 'methods' => self::methods(),
            'types' => array_map(fn (EntryType $t) => ['value' => $t->value, 'label' => $t->label()], $types),
            'decimals' => $this->extras->decimals(),
            'can' => ['create' => $this->policy->create($user, $a), 'refund' => $this->policy->refund($user, $a), 'void' => $this->policy->void($user, $a)],
        ];
    }

    /** @return list<array{value: string, label: string}> */
    private static function methods(): array
    {
        return PaymentMethod::options();
    }

    /** @return array<string, mixed> */
    private function entryRow(PaymentEntry $e): array
    {
        return [
            'id' => $e->id, 'number' => $e->number, 'type' => $e->type->value, 'type_label' => $e->type->label(),
            'status' => $e->status->value, 'status_label' => $e->status->label(), 'method' => $e->method?->label(),
            'amount' => $e->amount, 'sign' => $e->type->cashSign(), 'currency' => $e->currency, 'reference' => $e->reference,
            'received_at' => $e->received_at->toIso8601String(), 'created_by' => $e->creator->name,
        ];
    }

    /** Delegação onde o movimento fica registado: a pedida, se for do documento e acessível; senão a activa ou a primeira possível. */
    private function entryBranch(Request $request, User $user, PaymentAccount $a): int
    {
        $allowed = $this->policy->branches($user, $a);
        $requested = $request->integer('branch_id');
        if ($requested > 0) {
            abort_unless(in_array($requested, $allowed, true), 403);

            return $requested;
        }
        $active = app(ActiveBranch::class)->get($user)?->id;

        return in_array($active, $allowed, true) ? (int) $active : $allowed[0];
    }

    /**
     * @return array{0: int, 1: list<array{value: string, label: string}>}
     */
    private function branchContext(Request $request): array
    {
        $user = self::user($request);
        $branches = $this->access->selectableBranches($user);
        $requested = $request->integer('branch');
        $active = app(ActiveBranch::class)->get($user);
        $id = $requested > 0 ? $requested : ($active !== null ? $active->id : ($branches->first()->id ?? 0));
        abort_if($id > 0 && ! $this->access->canAccess($user, $id), 403);

        return [$id, array_values($branches->map(fn (Branch $b) => ['value' => (string) $b->id, 'label' => $b->name])->all())];
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    public static function toast(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }
}

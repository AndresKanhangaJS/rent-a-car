<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Customers\Application\Actions\BlockedElsewhere;
use App\Modules\Customers\Application\Actions\ChangeCustomerStatus;
use App\Modules\Customers\Application\Actions\CustomerEligibility;
use App\Modules\Customers\Application\Actions\RegisterCustomer;
use App\Modules\Customers\Application\Actions\UpdateCustomer;
use App\Modules\Customers\Application\DocumentExpiry;
use App\Modules\Customers\Domain\Enums\CustomerStatus;
use App\Modules\Customers\Domain\Enums\CustomerType;
use App\Modules\Customers\Domain\Enums\IdDocumentType;
use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Customers\Domain\Models\CustomerBlock;
use App\Modules\Customers\Domain\Models\CustomerBlockReason;
use App\Modules\Customers\Domain\Models\Driver;
use App\Modules\Customers\Http\Requests\CustomerFiscalRequest;
use App\Modules\Customers\Http\Requests\CustomerRequest;
use App\Modules\Customers\Http\Resources\CustomerResource;
use App\Modules\Identity\Application\ActiveBranch;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Payments\Application\Actions\CustomerBalance;
use App\Modules\Pricing\Application\Actions\BranchExtras;
use App\Modules\Shared\Http\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    private const array LIST_RELATIONS = ['branch:id,code,name', 'individual'];

    public function index(Request $request, ActiveBranch $activeBranch, BranchAccess $access): Response
    {
        Gate::authorize('viewAny', Customer::class);
        /** @var User $user */
        $user = $request->user();

        $list = ListQuery::fromRequest($request, ['name', 'created_at'], 'name');
        $filters = [
            'branch' => $request->has('branch') ? $request->string('branch')->toString() : (string) ($activeBranch->get($user)->id ?? ''),
            'type' => CustomerType::tryFrom($request->string('type')->toString())->value ?? '',
            'status' => CustomerStatus::tryFrom($request->string('status')->toString())->value ?? '',
        ];

        $query = Customer::query()
            ->with(self::LIST_RELATIONS)
            ->when($filters['branch'] !== '', fn (Builder $q) => $q->where('branch_id', (int) $filters['branch']))
            ->when($filters['type'] !== '', fn (Builder $q) => $q->where('type', $filters['type']))
            ->when($filters['status'] !== '', fn (Builder $q) => $q->where('status', $filters['status']))
            ->when($list->search !== '', fn (Builder $q) => self::search($q, $list->search))
            ->orderBy($list->sort, $list->direction)
            ->orderBy('id');

        return Inertia::render('customers/index', [
            'customers' => CustomerResource::collection($query->paginate($list->perPage)->withQueryString()),
            'filters' => [...$list->toArray(), ...$filters],
            'options' => [
                'branches' => $access->selectableBranches($user)->map(fn (Branch $b) => ['value' => (string) $b->id, 'label' => $b->name])->values(),
                'types' => CustomerType::options(),
                'statuses' => CustomerStatus::options(),
            ],
            'can' => ['create' => $user->can('create', Customer::class), 'import' => $user->can('import', Customer::class)],
        ]);
    }

    public function create(Request $request, BranchAccess $access): Response
    {
        Gate::authorize('create', Customer::class);

        return Inertia::render('customers/form', ['customer' => null, 'options' => $this->formOptions($request, $access)]);
    }

    public function store(CustomerRequest $request, RegisterCustomer $register, BlockedElsewhere $blockedElsewhere): RedirectResponse
    {
        $customer = $register->handle($request->validated(), $request->user());

        // RN-13 / D7a: aceita, mas avisa.
        $warnings = $blockedElsewhere->handle($customer);
        Inertia::flash('toast', $warnings === []
            ? ['type' => 'success', 'message' => "Cliente {$customer->name} registado."]
            : ['type' => 'warning', 'message' => 'Cliente registado, mas está bloqueado noutra delegação: '.implode('; ', $warnings)]);

        return to_route('customers.show', $customer);
    }

    public function show(Request $request, Customer $customer, CustomerEligibility $eligibility): Response
    {
        Gate::authorize('view', $customer);
        /** @var User $user */
        $user = $request->user();

        $customer->load(['branch:id,code,name', 'individual', 'company']);

        // Dados pessoais: consulta à ficha auditada (spec §4).
        activity('customers')->event('viewed')->causedBy($user)->performedOn($customer)->log('Ficha de cliente consultada');

        $drivers = $customer->drivers()->orderByDesc('is_primary')->orderBy('full_name')->get()
            ->map(fn (Driver $d) => [
                'id' => $d->id,
                'full_name' => $d->full_name,
                'birth_date' => $d->birth_date->toDateString(),
                'licence_number' => $d->licence_number,
                'licence_country' => $d->licence_country,
                'licence_issued_on' => $d->licence_issued_on->toDateString(),
                'licence_expires_on' => $d->licence_expires_on->toDateString(),
                'licence_expiry' => DocumentExpiry::state($d->licence_expires_on),
                'licence_categories' => $d->licence_categories,
                'is_primary' => $d->is_primary,
                'is_active' => $d->is_active,
            ]);

        $blocks = $customer->blocks()->with(['reason:id,name', 'author:id,name'])
            ->orderByDesc('created_at')->orderByDesc('id')->limit(50)->get()
            ->map(fn (CustomerBlock $b) => [
                'id' => $b->id,
                'action' => $b->action,
                'reason' => $b->reason->name,
                'notes' => $b->notes,
                'author' => $b->author?->name,
                'created_at' => $b->created_at->toIso8601String(),
            ]);

        return Inertia::render('customers/show', [
            'customer' => CustomerResource::make($customer),
            'drivers' => $drivers,
            'blocks' => $blocks,
            'eligibility' => $eligibility->handle($customer),
            // Pagamentos Y10: totais em dívida e em crédito em todas as delegações.
            'balance' => $user->hasPermissionTo(Permission::PaymentsView->value) ? app(CustomerBalance::class)->handle($customer->id) : null,
            'decimals' => app(BranchExtras::class)->decimals(),
            'blockReasons' => $user->can('block', $customer)
                ? CustomerBlockReason::query()->active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name'])
                    ->map(fn (CustomerBlockReason $r) => ['value' => (string) $r->id, 'label' => $r->name])
                : [],
        ]);
    }

    public function edit(Request $request, Customer $customer, BranchAccess $access): Response
    {
        Gate::authorize('update', $customer);

        return Inertia::render('customers/form', [
            'customer' => CustomerResource::make($customer->load(['individual', 'company'])),
            'options' => $this->formOptions($request, $access),
        ]);
    }

    public function update(CustomerRequest $request, Customer $customer, UpdateCustomer $update): RedirectResponse
    {
        $update->handle($customer, $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cliente actualizado.']);

        return to_route('customers.show', $customer);
    }

    public function updateFiscal(CustomerFiscalRequest $request, Customer $customer, UpdateCustomer $update): RedirectResponse
    {
        $update->handle($customer, $request->validated(), fiscalOnly: true);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dados fiscais actualizados.']);

        return back();
    }

    public function updateStatus(Request $request, Customer $customer, ChangeCustomerStatus $change): RedirectResponse
    {
        Gate::authorize('update', $customer);
        $request->validate(['active' => ['required', 'boolean']]);

        $customer = $change->handle($customer, $request->boolean('active'));
        Inertia::flash('toast', ['type' => 'success', 'message' => "Cliente {$customer->status->label()}."]);

        return back();
    }

    /** Pesquisa rápida para reservas/contratos (JSON). */
    public function lookup(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Customer::class);
        $q = trim($request->string('q')->toString());

        if (mb_strlen($q) < 2) {
            return response()->json(['data' => []]);
        }

        $results = self::search(Customer::query()->with('individual'), $q)
            ->when($request->integer('branch') > 0, fn (Builder $w) => $w->where('branch_id', $request->integer('branch')))
            ->orderBy('name')->limit(10)->get()
            ->map(fn (Customer $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'type' => $c->type->value,
                'status' => $c->status->value,
                'status_label' => $c->status->label(),
                'document' => $c->individual->id_document_number ?? $c->nif,
                'phone' => $c->phone,
            ]);

        return response()->json(['data' => $results]);
    }

    /**
     * RF-03 / CA-09: nome (início de palavra), email, NIF, documento e telefone normalizados.
     *
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    private static function search(Builder $query, string $term): Builder
    {
        $like = addcslashes($term, '%_\\');
        $code = Customer::normalizeCode($term);
        $digits = Customer::normalizePhone($term);

        return $query->where(fn (Builder $w) => $w
            ->where('name', 'like', $like.'%')
            ->orWhere('name', 'like', '% '.$like.'%')
            ->orWhere('email', 'like', $like.'%')
            ->when($code !== null && strlen($code) >= 3, fn (Builder $q) => $q
                ->orWhere('nif_normalized', 'like', $code.'%')
                ->orWhereHas('individual', fn (Builder $i) => $i->where('id_document_number_normalized', 'like', $code.'%')))
            ->when(strlen($digits) >= 6, fn (Builder $q) => $q
                ->orWhere('phone_normalized', 'like', $digits.'%')
                ->orWhere('phone_normalized', 'like', '244'.$digits.'%')));
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(Request $request, BranchAccess $access): array
    {
        /** @var User $user */
        $user = $request->user();

        return [
            'branches' => $access->selectableBranches($user)->map(fn (Branch $b) => ['value' => (string) $b->id, 'label' => $b->name])->values(),
            'types' => CustomerType::options(),
            'documentTypes' => IdDocumentType::options(),
        ];
    }
}

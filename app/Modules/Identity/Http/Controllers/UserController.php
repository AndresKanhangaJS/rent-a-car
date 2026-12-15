<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Application\Actions\ChangeUserStatus;
use App\Modules\Identity\Application\Actions\CreateUser;
use App\Modules\Identity\Application\Actions\SendInvitation;
use App\Modules\Identity\Application\Actions\UpdateUser;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Identity\Http\Requests\UserRequest;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Shared\Http\ListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request, BranchAccess $access): Response
    {
        Gate::authorize('viewAny', User::class);

        $list = ListQuery::fromRequest($request, ['name', 'email', 'last_login_at', 'created_at'], 'name');
        $status = $request->string('status')->toString();
        $role = Role::tryFrom($request->string('role')->toString());
        $branchId = $request->integer('branch') ?: null;
        $actor = $request->user();

        $query = User::query()
            ->select(['id', 'name', 'email', 'email_verified_at', 'is_active', 'invited_at', 'activated_at', 'last_login_at', 'two_factor_confirmed_at', 'created_at'])
            ->with(['roles:id,name', 'branches:id,code,name']);

        if (! $access->hasGlobalAccess($actor)) {
            $query->whereHas('branches', fn ($q) => $q->whereIn('branches.id', $access->branchIdsFor($actor)));
        }

        $list->applySearch($query, ['name', 'email'])
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($role, fn ($q) => $q->role($role->value))
            ->when($branchId, fn ($q) => $q->whereHas('branches', fn ($b) => $b->whereKey($branchId)))
            ->orderBy($list->sort, $list->direction)
            ->orderBy('id');

        return Inertia::render('admin/users/index', [
            'users' => UserResource::collection($query->paginate($list->perPage)->withQueryString()),
            'filters' => [...$list->toArray(), 'status' => $status, 'role' => $role->value ?? '', 'branch' => $branchId],
            'roles' => Role::options(),
            'branches' => $access->selectableBranches($actor),
            'can' => ['create' => $actor->can('create', User::class)],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', User::class);

        return Inertia::render('admin/users/form', [
            'user' => null,
            'roles' => Role::options(),
            'branches' => Branch::query()->active()->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    public function store(UserRequest $request, CreateUser $create): RedirectResponse
    {
        $user = $create->handle(
            $request->validated('name'), $request->validated('email'), $request->role(), $request->branchIds(), $request->user(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Utilizador criado. Convite enviado para {$user->email}."]);

        return to_route('admin.users.index');
    }

    public function edit(User $user): Response
    {
        Gate::authorize('update', $user);

        $user->load(['roles:id,name', 'branches:id,code,name']);

        return Inertia::render('admin/users/form', [
            'user' => UserResource::make($user),
            'roles' => Role::options(),
            'branches' => Branch::query()->active()->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    public function update(UserRequest $request, User $user, UpdateUser $update): RedirectResponse
    {
        $update->handle(
            $user, $request->validated('name'), $request->validated('email'), $request->role(), $request->branchIds(), $request->user(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Utilizador actualizado.']);

        return to_route('admin.users.index');
    }

    public function updateStatus(Request $request, User $user, ChangeUserStatus $change): RedirectResponse
    {
        Gate::authorize('manageAccess', $user);
        $request->validate(['active' => ['required', 'boolean']]);

        $change->handle($user, $request->boolean('active'));

        Inertia::flash('toast', ['type' => 'success', 'message' => $user->is_active ? 'Utilizador activado.' : 'Utilizador desactivado.']);

        return back();
    }

    public function resendInvitation(User $user, SendInvitation $send): RedirectResponse
    {
        Gate::authorize('manageAccess', $user);

        $key = 'invitation:'.$user->id;
        abort_if(RateLimiter::tooManyAttempts($key, 3), 429, 'Demasiados reenvios. Tente mais tarde.');
        RateLimiter::hit($key, 3600);

        // Só contas que nunca definiram password: impede tomar uma conta activa alterando-lhe o email e reenviando o convite.
        abort_if($user->activated_at !== null, 422, 'Este utilizador já activou a conta.');

        $send->handle($user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Convite reenviado.']);

        return back();
    }
}

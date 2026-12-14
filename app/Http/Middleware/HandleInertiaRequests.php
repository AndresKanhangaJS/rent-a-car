<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Modules\Identity\Application\ActiveBranch;
use App\Modules\Organization\Application\BranchAccess;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => fn () => $this->auth($request),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Dados de sessão para a UI: o frontend usa-os só para mostrar/esconder elementos.
     * A autorização efectiva é sempre feita no servidor (Policies).
     *
     * @return array<string, mixed>
     */
    private function auth(Request $request): array
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return ['user' => null, 'role' => null, 'permissions' => [], 'branches' => [], 'activeBranch' => null];
        }

        $role = $user->role();
        $activeBranch = app(ActiveBranch::class)->get($user);

        return [
            // Lista explícita: nunca partilhar o modelo completo (relações, segredos, campos internos).
            'user' => $user->only(['id', 'name', 'email', 'email_verified_at']),
            'role' => $role ? ['value' => $role->value, 'label' => $role->label(), 'global' => $role->isGlobal()] : null,
            'permissions' => $user->getAllPermissions()->pluck('name')->values(),
            'branches' => app(BranchAccess::class)->selectableBranches($user),
            'activeBranch' => $activeBranch?->only(['id', 'code', 'name']),
        ];
    }
}

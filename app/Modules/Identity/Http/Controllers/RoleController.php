<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Identity\Domain\Enums\Role;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Matriz papéis × permissões (RF-07). Só leitura: o catálogo é definido em código.
 */
class RoleController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->hasPermissionTo(Permission::RolesView->value), 403);

        return Inertia::render('admin/roles/index', [
            'roles' => array_map(fn (Role $role) => [
                'value' => $role->value,
                'label' => $role->label(),
                'global' => $role->isGlobal(),
                'requires_mfa' => $role->requiresMfa(),
                'permissions' => array_map(fn (Permission $p) => $p->value, $role->permissions()),
            ], Role::cases()),
            'permissions' => array_map(fn (Permission $p) => [
                'value' => $p->value, 'label' => $p->label(), 'group' => $p->group(),
            ], Permission::cases()),
        ]);
    }
}

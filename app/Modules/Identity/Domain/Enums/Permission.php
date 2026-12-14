<?php

namespace App\Modules\Identity\Domain\Enums;

/**
 * Catálogo de permissões (`<módulo>.<recurso>.<acção>`). Fonte de verdade sincronizada na BD
 * pelo seeder `RolesAndPermissionsSeeder`. Novas permissões: acrescentar aqui e em Role::permissions().
 */
enum Permission: string
{
    case BranchesView = 'administration.branches.view';
    case BranchesCreate = 'administration.branches.create';
    case BranchesUpdate = 'administration.branches.update';
    case UsersView = 'administration.users.view';
    case UsersCreate = 'administration.users.create';
    case UsersUpdate = 'administration.users.update';
    case RolesView = 'administration.roles.view';
    case AuditView = 'administration.audit.view';
    case HorizonView = 'system.horizon.view';

    public function label(): string
    {
        return match ($this) {
            self::BranchesView => 'Ver delegações',
            self::BranchesCreate => 'Criar delegações',
            self::BranchesUpdate => 'Editar e activar/desactivar delegações',
            self::UsersView => 'Ver utilizadores',
            self::UsersCreate => 'Criar utilizadores',
            self::UsersUpdate => 'Editar e activar/desactivar utilizadores',
            self::RolesView => 'Ver papéis e permissões',
            self::AuditView => 'Consultar auditoria',
            self::HorizonView => 'Monitor de filas (Horizon)',
        };
    }

    public function group(): string
    {
        return match (explode('.', $this->value)[0]) {
            'administration' => 'Administração',
            default => 'Sistema',
        };
    }
}

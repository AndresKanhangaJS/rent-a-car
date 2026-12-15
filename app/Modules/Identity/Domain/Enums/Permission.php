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

    case VehiclesView = 'fleet.vehicles.view';
    case VehiclesCreate = 'fleet.vehicles.create';
    case VehiclesUpdate = 'fleet.vehicles.update';
    case VehiclesChangeStatus = 'fleet.vehicles.change-status';
    case VehiclesImport = 'fleet.vehicles.import';
    case TransfersView = 'fleet.transfers.view';
    case TransfersRequest = 'fleet.transfers.request';
    case TransfersDispatch = 'fleet.transfers.dispatch';
    case TransfersReceive = 'fleet.transfers.receive';
    case CategoriesManage = 'fleet.categories.manage';
    case CatalogManage = 'fleet.catalog.manage';
    case StatusesManage = 'fleet.statuses.manage';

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
            self::VehiclesView => 'Ver viaturas',
            self::VehiclesCreate => 'Registar viaturas',
            self::VehiclesUpdate => 'Editar viaturas e registar km',
            self::VehiclesChangeStatus => 'Alterar estado de viaturas',
            self::VehiclesImport => 'Importar viaturas',
            self::TransfersView => 'Ver transferências',
            self::TransfersRequest => 'Pedir e cancelar transferências',
            self::TransfersDispatch => 'Expedir transferências',
            self::TransfersReceive => 'Receber transferências',
            self::CategoriesManage => 'Gerir categorias',
            self::CatalogManage => 'Gerir marcas e modelos',
            self::StatusesManage => 'Gerir estados de viatura',
        };
    }

    public function group(): string
    {
        return match (explode('.', $this->value)[0]) {
            'administration' => 'Administração',
            'fleet' => 'Frota',
            default => 'Sistema',
        };
    }
}

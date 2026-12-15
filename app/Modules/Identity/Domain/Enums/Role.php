<?php

namespace App\Modules\Identity\Domain\Enums;

/**
 * Papéis iniciais (confirmados pelo product owner, 2026-12-14). Um papel por utilizador (ADR 005 revisto).
 */
enum Role: string
{
    case SystemAdministrator = 'system-administrator';
    case Management = 'management';
    case Finance = 'finance';
    case Auditor = 'auditor';
    case BranchManager = 'branch-manager';
    case CounterAgent = 'counter-agent';
    case FleetTechnician = 'fleet-technician';

    public function label(): string
    {
        return match ($this) {
            self::SystemAdministrator => 'Administrador de Sistema',
            self::Management => 'Direcção',
            self::Finance => 'Financeiro',
            self::Auditor => 'Auditor',
            self::BranchManager => 'Gestor de Delegação',
            self::CounterAgent => 'Agente de Balcão',
            self::FleetTechnician => 'Técnico de Frota',
        };
    }

    /** Acesso a todas as delegações (sem afectação). */
    public function isGlobal(): bool
    {
        return in_array($this, [self::SystemAdministrator, self::Management, self::Finance, self::Auditor], true);
    }

    /** MFA obrigatório (D4). */
    public function requiresMfa(): bool
    {
        return in_array($this, [self::SystemAdministrator, self::Management, self::Finance, self::BranchManager], true);
    }

    /**
     * Permissões por papel (secção 9 de cada especificação: Administração, Frota).
     * Após alterar: `php artisan db:seed --class=RolesAndPermissionsSeeder`.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        $fleetHq = [
            Permission::VehiclesView, Permission::VehiclesCreate, Permission::VehiclesUpdate,
            Permission::VehiclesChangeStatus, Permission::VehiclesImport,
            Permission::TransfersView, Permission::TransfersRequest, Permission::TransfersDispatch, Permission::TransfersReceive,
            Permission::CategoriesManage, Permission::CatalogManage, Permission::StatusesManage,
        ];

        // Spec Preços §9 (P10).
        $pricingHq = [
            Permission::PricingView, Permission::PricingManage, Permission::PricingAgreementsManage,
            Permission::PricingTaxesManage, Permission::PricingCurrenciesManage, Permission::PricingImport,
        ];

        // Spec Clientes §9 (D7, D13).
        $customersHq = [
            Permission::CustomersView, Permission::CustomersCreate, Permission::CustomersUpdate, Permission::CustomersUpdateFiscal,
            Permission::CustomersBlock, Permission::CustomersImport, Permission::CustomerBlockReasonsManage,
        ];

        return match ($this) {
            self::SystemAdministrator => Permission::cases(),
            self::Management => [Permission::BranchesView, ...$fleetHq, ...$customersHq, ...$pricingHq],
            self::Finance => [Permission::VehiclesView, Permission::CustomersView, Permission::CustomersUpdateFiscal, Permission::PricingView],
            self::Auditor => [
                Permission::BranchesView, Permission::UsersView, Permission::RolesView, Permission::AuditView,
                Permission::VehiclesView, Permission::TransfersView,
                Permission::CustomersView,
                Permission::PricingView,
            ],
            self::BranchManager => [
                Permission::BranchesView, Permission::UsersView,
                Permission::VehiclesView, Permission::VehiclesChangeStatus,
                Permission::TransfersView, Permission::TransfersDispatch, Permission::TransfersReceive,
                Permission::CustomersView, Permission::CustomersCreate, Permission::CustomersUpdate, Permission::CustomersUpdateFiscal,
                Permission::CustomersBlock,
                Permission::PricingView, Permission::PricingManage, Permission::PricingAgreementsManage, Permission::PricingImport,
            ],
            self::CounterAgent => [
                Permission::VehiclesView,
                Permission::CustomersView, Permission::CustomersCreate, Permission::CustomersUpdate, Permission::CustomersUpdateFiscal,
                Permission::PricingView,
            ],
            self::FleetTechnician => [
                Permission::VehiclesView, Permission::VehiclesCreate, Permission::VehiclesUpdate,
                Permission::VehiclesChangeStatus, Permission::VehiclesImport,
                Permission::TransfersView, Permission::TransfersDispatch, Permission::TransfersReceive,
            ],
        };
    }

    /**
     * @return list<array{value: string, label: string, global: bool}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $role) => ['value' => $role->value, 'label' => $role->label(), 'global' => $role->isGlobal()],
            self::cases(),
        );
    }
}

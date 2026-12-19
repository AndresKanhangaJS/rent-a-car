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
    case ReservationsAgent = 'reservations-agent';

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
            self::ReservationsAgent => 'Central de Reservas',
        };
    }

    /** Acesso a todas as delegações (sem afectação). */
    public function isGlobal(): bool
    {
        return in_array($this, [self::SystemAdministrator, self::Management, self::Finance, self::Auditor, self::ReservationsAgent], true);
    }

    /** MFA obrigatório (D4). */
    public function requiresMfa(): bool
    {
        // Central de Reservas: acesso global a dados de clientes (revisão de segurança, product owner 2026-12-15).
        return in_array($this, [self::SystemAdministrator, self::Management, self::Finance, self::BranchManager, self::ReservationsAgent], true);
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

        // Spec Reservas §9 (R13, R14).
        $reservationsDesk = [
            Permission::ReservationsView, Permission::ReservationsCreate, Permission::ReservationsUpdate, Permission::ReservationsCancel,
        ];

        // Spec Contratos §9 (C8).
        $rentalsDesk = [
            Permission::RentalsView, Permission::RentalsCreate, Permission::RentalsCheckOut, Permission::RentalsExtend,
            Permission::RentalsCheckIn, Permission::RentalsClose, Permission::RentalsCancel,
        ];
        $rentalsManager = [...$rentalsDesk, Permission::RentalsSwap, Permission::RentalsApprove, Permission::RentalsSettingsManage];

        // Spec Pagamentos §9 (Y8, Y9).
        $paymentsDesk = [Permission::PaymentsView, Permission::PaymentsCreate];
        $paymentsManager = [...$paymentsDesk, Permission::PaymentsRefund, Permission::PaymentsVoid];

        // Spec Facturação §9 (F11): o administrador de sistema não emite nem corrige documentos.
        $billingDesk = [Permission::BillingView, Permission::BillingIssue];
        $billingManager = [...$billingDesk, Permission::BillingCreditNotes, Permission::BillingCancel];
        $billingWrite = [Permission::BillingIssue, Permission::BillingCreditNotes, Permission::BillingCancel, Permission::BillingAgtManage, Permission::BillingSeriesManage, Permission::BillingSettingsManage];

        return match ($this) {
            // Revisão de segurança: segregação de funções; o administrador vê pagamentos mas não mexe em dinheiro.
            self::SystemAdministrator => array_values(array_filter(Permission::cases(),
                fn (Permission $p) => ! in_array($p, [Permission::PaymentsCreate, Permission::PaymentsRefund, Permission::PaymentsVoid, ...$billingWrite], true))),
            self::Management => [
                Permission::BranchesView, ...$fleetHq, ...$customersHq, ...$pricingHq, ...$reservationsDesk,
                Permission::ReservationsSettingsManage, Permission::ReservationsDiscountLimitsManage,
                ...$rentalsManager, Permission::RentalsCatalogManage,
                Permission::PaymentsView,
                Permission::BillingView,
            ],
            self::Finance => [
                Permission::VehiclesView, Permission::CustomersView, Permission::CustomersUpdateFiscal, Permission::PricingView, Permission::ReservationsView, Permission::RentalsView,
                ...$paymentsManager,
                ...$billingManager, Permission::BillingAgtManage, Permission::BillingSeriesManage, Permission::BillingSettingsManage, Permission::BillingSaftExport,
            ],
            self::Auditor => [
                Permission::BranchesView, Permission::UsersView, Permission::RolesView, Permission::AuditView,
                Permission::VehiclesView, Permission::TransfersView,
                Permission::CustomersView,
                Permission::PricingView,
                Permission::ReservationsView,
                Permission::RentalsView,
                Permission::PaymentsView,
                Permission::BillingView, Permission::BillingSaftExport,
            ],
            self::BranchManager => [
                Permission::BranchesView, Permission::UsersView,
                Permission::VehiclesView, Permission::VehiclesChangeStatus,
                Permission::TransfersView, Permission::TransfersDispatch, Permission::TransfersReceive,
                Permission::CustomersView, Permission::CustomersCreate, Permission::CustomersUpdate, Permission::CustomersUpdateFiscal,
                Permission::CustomersBlock,
                Permission::PricingView, Permission::PricingManage, Permission::PricingAgreementsManage, Permission::PricingImport,
                ...$reservationsDesk, Permission::ReservationsSettingsManage,
                ...$rentalsManager,
                ...$paymentsManager,
                ...$billingManager,
            ],
            self::CounterAgent => [
                Permission::VehiclesView,
                Permission::CustomersView, Permission::CustomersCreate, Permission::CustomersUpdate, Permission::CustomersUpdateFiscal,
                Permission::PricingView,
                ...$reservationsDesk,
                ...$rentalsDesk,
                ...$paymentsDesk,
                ...$billingDesk,
            ],
            self::FleetTechnician => [
                Permission::VehiclesView, Permission::VehiclesCreate, Permission::VehiclesUpdate,
                Permission::VehiclesChangeStatus, Permission::VehiclesImport,
                Permission::TransfersView, Permission::TransfersDispatch, Permission::TransfersReceive,
            ],
            self::ReservationsAgent => [
                Permission::VehiclesView,
                Permission::CustomersView, Permission::CustomersCreate, Permission::CustomersUpdate,
                Permission::PricingView,
                ...$reservationsDesk,
                Permission::RentalsView,
                Permission::BillingView,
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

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

    case CustomersView = 'customers.view';
    case CustomersCreate = 'customers.create';
    case CustomersUpdate = 'customers.update';
    case CustomersUpdateFiscal = 'customers.update-fiscal';
    case CustomersBlock = 'customers.block';
    case CustomersImport = 'customers.import';
    case CustomerBlockReasonsManage = 'customers.block-reasons.manage';

    case PricingView = 'pricing.view';
    case PricingManage = 'pricing.manage';
    case PricingAgreementsManage = 'pricing.agreements.manage';
    case PricingTaxesManage = 'pricing.taxes.manage';
    case PricingCurrenciesManage = 'pricing.currencies.manage';
    case PricingImport = 'pricing.import';

    case ReservationsView = 'reservations.view';
    case ReservationsCreate = 'reservations.create';
    case ReservationsUpdate = 'reservations.update';
    case ReservationsCancel = 'reservations.cancel';
    case ReservationsSettingsManage = 'reservations.settings.manage';
    case ReservationsDiscountLimitsManage = 'reservations.discount-limits.manage';

    case RentalsView = 'rentals.contracts.view';
    case RentalsCreate = 'rentals.contracts.create';
    case RentalsCheckOut = 'rentals.contracts.check-out';
    case RentalsExtend = 'rentals.contracts.extend';
    case RentalsSwap = 'rentals.contracts.swap';
    case RentalsCheckIn = 'rentals.contracts.check-in';
    case RentalsClose = 'rentals.contracts.close';
    case RentalsApprove = 'rentals.contracts.approve';
    case RentalsCancel = 'rentals.contracts.cancel';
    case RentalsSettingsManage = 'rentals.settings.manage';
    case RentalsCatalogManage = 'rentals.catalog.manage';

    case PaymentsView = 'payments.entries.view';
    case PaymentsCreate = 'payments.entries.create';
    case PaymentsRefund = 'payments.refunds.create';
    case PaymentsVoid = 'payments.entries.void';

    case BillingView = 'billing.documents.view';
    case BillingIssue = 'billing.documents.issue';
    case BillingCreditNotes = 'billing.credit_notes.create';
    case BillingCancel = 'billing.documents.cancel';
    case BillingAgtManage = 'billing.agt.manage';
    case BillingSeriesManage = 'billing.series.manage';
    case BillingSettingsManage = 'billing.settings.manage';
    case BillingSaftExport = 'billing.saft.export';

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
            self::CustomersView => 'Ver clientes',
            self::CustomersCreate => 'Registar clientes',
            self::CustomersUpdate => 'Editar clientes, condutores e estado',
            self::CustomersUpdateFiscal => 'Editar dados fiscais de clientes',
            self::CustomersBlock => 'Bloquear e desbloquear clientes',
            self::CustomersImport => 'Importar clientes',
            self::CustomerBlockReasonsManage => 'Gerir motivos de bloqueio',
            self::PricingView => 'Ver preços e fazer cotações',
            self::PricingManage => 'Gerir tarifários, épocas, extras e configuração',
            self::PricingAgreementsManage => 'Gerir acordos corporativos',
            self::PricingTaxesManage => 'Gerir taxas de imposto',
            self::PricingCurrenciesManage => 'Gerir moedas',
            self::PricingImport => 'Importar preços',
            self::ReservationsView => 'Ver reservas e disponibilidade',
            self::ReservationsCreate => 'Criar reservas',
            self::ReservationsUpdate => 'Alterar e confirmar reservas',
            self::ReservationsCancel => 'Cancelar reservas e registar não comparência',
            self::ReservationsSettingsManage => 'Configurar reservas da delegação',
            self::ReservationsDiscountLimitsManage => 'Gerir limites de desconto',
            self::RentalsView => 'Ver contratos',
            self::RentalsCreate => 'Abrir contratos',
            self::RentalsCheckOut => 'Entregar viaturas (check-out)',
            self::RentalsExtend => 'Prolongar contratos',
            self::RentalsSwap => 'Trocar a viatura de um contrato',
            self::RentalsCheckIn => 'Receber viaturas (check-in)',
            self::RentalsClose => 'Fechar contratos',
            self::RentalsApprove => 'Avaliar danos e aprovar prolongamentos com preço mais baixo',
            self::RentalsCancel => 'Cancelar contratos antes da entrega',
            self::RentalsSettingsManage => 'Configurar contratos da delegação',
            self::RentalsCatalogManage => 'Gerir condições gerais e lista de verificação',
            self::PaymentsView => 'Ver pagamentos e valores em dívida',
            self::PaymentsCreate => 'Registar pagamentos e cauções',
            self::PaymentsRefund => 'Reembolsar pagamentos',
            self::PaymentsVoid => 'Anular movimentos do próprio dia',
            self::BillingView => 'Ver documentos fiscais',
            self::BillingIssue => 'Emitir documentos pendentes',
            self::BillingCreditNotes => 'Emitir notas de crédito',
            self::BillingCancel => 'Anular facturas e notas de crédito',
            self::BillingAgtManage => 'Acompanhar a comunicação à AGT',
            self::BillingSeriesManage => 'Gerir séries de documentos',
            self::BillingSettingsManage => 'Configurar o emitente e as isenções',
            self::BillingSaftExport => 'Exportar SAF-T (AO)',
        };
    }

    public function group(): string
    {
        return match (explode('.', $this->value)[0]) {
            'administration' => 'Administração',
            'fleet' => 'Frota',
            'customers' => 'Clientes',
            'pricing' => 'Preços',
            default => 'Sistema',
        };
    }
}

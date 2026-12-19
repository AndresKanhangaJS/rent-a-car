import { Link } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Building2,
    Car,
    CircleDot,
    Calculator,
    CalendarCheck,
    CalendarDays,
    CalendarRange,
    Coins,
    Contact,
    Handshake,
    PackagePlus,
    Percent,
    Receipt,
    OctagonX,
    FileText,
    FileWarning,
    ListOrdered,
    FileUp,
    HandCoins,
    Wallet,
    LayoutGrid,
    Layers,
    ScrollText,
    Settings2,
    ShieldCheck,
    Tags,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCan } from '@/hooks/use-can';
import { dashboard } from '@/routes';
import admin from '@/routes/admin';
import customers from '@/routes/customers';
import pricing from '@/routes/pricing';
import rentals from '@/routes/rentals';
import reservations from '@/routes/reservations';
import fleet from '@/routes/fleet';
import imports from '@/routes/imports';
import payments from '@/routes/payments';
import billing from '@/routes/billing';
import type { NavItem } from '@/types';

type GuardedNavItem = NavItem & { permission?: string | string[] };

const mainNavItems: GuardedNavItem[] = [
    { title: 'Painel', href: dashboard(), icon: LayoutGrid },
];

const reservationNavItems: GuardedNavItem[] = [
    {
        title: 'Reservas',
        href: reservations.index(),
        icon: CalendarCheck,
        permission: 'reservations.view',
    },
    {
        title: 'Disponibilidade',
        href: reservations.availability(),
        icon: CalendarDays,
        permission: 'reservations.view',
    },
    {
        title: 'Configuração',
        href: reservations.settings.edit(),
        icon: Settings2,
        permission: [
            'reservations.settings.manage',
            'reservations.discount-limits.manage',
        ],
    },
];

const rentalNavItems: GuardedNavItem[] = [
    {
        title: 'Contratos',
        href: rentals.index(),
        icon: FileText,
        permission: 'rentals.contracts.view',
    },
    {
        title: 'Configuração',
        href: rentals.settings.edit(),
        icon: Settings2,
        permission: ['rentals.settings.manage', 'rentals.catalog.manage'],
    },
];

const paymentNavItems: GuardedNavItem[] = [
    {
        title: 'Movimentos do dia',
        href: payments.index(),
        icon: Wallet,
        permission: 'payments.entries.view',
    },
    {
        title: 'Valores em dívida',
        href: payments.debts(),
        icon: HandCoins,
        permission: 'payments.entries.view',
    },
];

const billingNavItems: GuardedNavItem[] = [
    {
        title: 'Documentos',
        href: billing.index(),
        icon: Receipt,
        permission: 'billing.documents.view',
    },
    {
        title: 'A facturar manualmente',
        href: billing.pending(),
        icon: FileWarning,
        permission: 'billing.documents.view',
    },
    {
        title: 'Séries',
        href: billing.series.index(),
        icon: ListOrdered,
        permission: 'billing.series.manage',
    },
    {
        title: 'Configuração',
        href: billing.settings(),
        icon: Settings2,
        permission: 'billing.settings.manage',
    },
];

const customerNavItems: GuardedNavItem[] = [
    {
        title: 'Clientes',
        href: customers.index(),
        icon: Contact,
        permission: 'customers.view',
    },
    {
        title: 'Motivos de bloqueio',
        href: customers.blockReasons.index(),
        icon: OctagonX,
        permission: 'customers.block-reasons.manage',
    },
];

const pricingNavItems: GuardedNavItem[] = [
    {
        title: 'Simulador de cotação',
        href: pricing.quote.show(),
        icon: Calculator,
        permission: 'pricing.view',
    },
    {
        title: 'Tarifários',
        href: pricing.ratePlans.index(),
        icon: Receipt,
        permission: 'pricing.view',
    },
    {
        title: 'Épocas',
        href: pricing.seasons.index(),
        icon: CalendarRange,
        permission: 'pricing.view',
    },
    {
        title: 'Extras',
        href: pricing.extras.index(),
        icon: PackagePlus,
        permission: 'pricing.view',
    },
    {
        title: 'Acordos corporativos',
        href: pricing.agreements.index(),
        icon: Handshake,
        permission: 'pricing.view',
    },
    {
        title: 'Impostos',
        href: pricing.taxRates.index(),
        icon: Percent,
        permission: 'pricing.view',
    },
    {
        title: 'Moedas',
        href: pricing.currencies.index(),
        icon: Coins,
        permission: 'pricing.view',
    },
];

const fleetNavItems: GuardedNavItem[] = [
    {
        title: 'Viaturas',
        href: fleet.vehicles.index(),
        icon: Car,
        permission: 'fleet.vehicles.view',
    },
    {
        title: 'Transferências',
        href: fleet.transfers.index(),
        icon: ArrowLeftRight,
        permission: 'fleet.transfers.view',
    },
    {
        title: 'Categorias',
        href: fleet.categories.index(),
        icon: Layers,
        permission: 'fleet.categories.manage',
    },
    {
        title: 'Marcas e modelos',
        href: fleet.makes.index(),
        icon: Tags,
        permission: 'fleet.catalog.manage',
    },
    {
        title: 'Estados',
        href: fleet.statuses.index(),
        icon: CircleDot,
        permission: 'fleet.statuses.manage',
    },
    {
        title: 'Importações',
        href: imports.index(),
        icon: FileUp,
        permission: [
            'fleet.vehicles.import',
            'fleet.categories.manage',
            'fleet.catalog.manage',
            'customers.import',
            'pricing.import',
        ],
    },
];

const adminNavItems: GuardedNavItem[] = [
    {
        title: 'Delegações',
        href: admin.branches.index(),
        icon: Building2,
        permission: 'administration.branches.view',
    },
    {
        title: 'Utilizadores',
        href: admin.users.index(),
        icon: Users,
        permission: 'administration.users.view',
    },
    {
        title: 'Papéis e permissões',
        href: admin.roles.index(),
        icon: ShieldCheck,
        permission: 'administration.roles.view',
    },
    {
        title: 'Auditoria',
        href: admin.audit.index(),
        icon: ScrollText,
        permission: 'administration.audit.view',
    },
];

export function AppSidebar() {
    const can = useCan();
    const visible = (items: GuardedNavItem[]) =>
        items.filter(
            (item) =>
                !item.permission ||
                [item.permission].flat().some((p) => can(p)),
        );
    const reservationItems = visible(reservationNavItems);
    const rentalItems = visible(rentalNavItems);
    const paymentItems = visible(paymentNavItems);
    const billingItems = visible(billingNavItems);
    const customerItems = visible(customerNavItems);
    const pricingItems = visible(pricingNavItems);
    const fleetItems = visible(fleetNavItems);
    const adminItems = visible(adminNavItems);

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain label="Operação" items={visible(mainNavItems)} />
                {reservationItems.length > 0 && (
                    <NavMain label="Reservas" items={reservationItems} />
                )}
                {rentalItems.length > 0 && (
                    <NavMain label="Contratos" items={rentalItems} />
                )}
                {paymentItems.length > 0 && (
                    <NavMain label="Pagamentos" items={paymentItems} />
                )}
                {billingItems.length > 0 && (
                    <NavMain label="Facturação" items={billingItems} />
                )}
                {customerItems.length > 0 && (
                    <NavMain label="Clientes" items={customerItems} />
                )}
                {pricingItems.length > 0 && (
                    <NavMain label="Preços" items={pricingItems} />
                )}
                {fleetItems.length > 0 && (
                    <NavMain label="Frota" items={fleetItems} />
                )}
                {adminItems.length > 0 && (
                    <NavMain label="Administração" items={adminItems} />
                )}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}

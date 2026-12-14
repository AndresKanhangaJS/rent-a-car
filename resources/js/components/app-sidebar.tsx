import { Link } from '@inertiajs/react';
import {
    Building2,
    LayoutGrid,
    ScrollText,
    ShieldCheck,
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
import type { NavItem } from '@/types';

type GuardedNavItem = NavItem & { permission?: string };

const mainNavItems: GuardedNavItem[] = [
    { title: 'Painel', href: dashboard(), icon: LayoutGrid },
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
        items.filter((item) => !item.permission || can(item.permission));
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

import { Head, Link, router } from '@inertiajs/react';
import {
    Mail,
    MoreHorizontal,
    Pencil,
    Plus,
    Power,
    ShieldCheck,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/data-table/empty-state';
import { FilterSelect } from '@/components/data-table/filter-select';
import { ListToolbar } from '@/components/data-table/list-toolbar';
import { Pagination } from '@/components/data-table/pagination';
import { SortableHeader } from '@/components/data-table/sortable-header';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useListFilters } from '@/hooks/use-list-filters';
import { formatDateTime } from '@/lib/format';
import usersRoutes from '@/routes/admin/users';
import type { BranchSummary, ListFilters, Option, Paginated } from '@/types';
import type { ManagedUser, RoleOption } from './types';

type Filters = ListFilters & {
    status: string;
    role: string;
    branch: number | null;
};

const statusOptions: Option[] = [
    { value: 'active', label: 'Activos' },
    { value: 'inactive', label: 'Inactivos' },
];

export default function UsersIndex({
    users,
    filters: initialFilters,
    roles,
    branches,
    can,
}: {
    users: Paginated<ManagedUser>;
    filters: Filters;
    roles: RoleOption[];
    branches: BranchSummary[];
    can: { create: boolean };
}) {
    const { filters, update, sortBy, isLoading } = useListFilters(
        usersRoutes.index().url,
        initialFilters,
    );
    const [toggling, setToggling] = useState<ManagedUser | null>(null);
    const [processing, setProcessing] = useState(false);
    const hasFilters =
        filters.search !== '' ||
        filters.status !== '' ||
        filters.role !== '' ||
        filters.branch !== null;
    const sort = {
        sort: filters.sort,
        direction: filters.direction,
        onSort: sortBy,
    };

    const confirmToggle = () => {
        if (!toggling) {
            return;
        }

        router.patch(
            usersRoutes.status(toggling.id).url,
            { active: !toggling.is_active },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => {
                    setProcessing(false);
                    setToggling(null);
                },
            },
        );
    };

    const resendInvitation = (user: ManagedUser) => {
        router.post(
            usersRoutes.invitation(user.id).url,
            {},
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Utilizadores" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Utilizadores"
                    description="Colaboradores com acesso ao sistema, papéis e delegações."
                    actions={
                        can.create && (
                            <Button asChild>
                                <Link href={usersRoutes.create()}>
                                    <Plus /> Novo utilizador
                                </Link>
                            </Button>
                        )
                    }
                />

                <div className="rounded-xl border bg-card">
                    <ListToolbar
                        search={filters.search}
                        onSearch={(search) => update({ search }, true)}
                        placeholder="Pesquisar por nome ou email"
                        isLoading={isLoading}
                    >
                        <FilterSelect
                            label="Papel"
                            allLabel="Todos os papéis"
                            value={filters.role}
                            options={roles}
                            onChange={(role) => update({ role })}
                        />
                        {branches.length > 1 && (
                            <FilterSelect
                                label="Delegação"
                                allLabel="Todas as delegações"
                                value={
                                    filters.branch ? String(filters.branch) : ''
                                }
                                options={branches.map((b) => ({
                                    value: String(b.id),
                                    label: b.name,
                                }))}
                                onChange={(branch) =>
                                    update({
                                        branch: branch ? Number(branch) : null,
                                    })
                                }
                            />
                        )}
                        <FilterSelect
                            label="Estado"
                            allLabel="Todos os estados"
                            value={filters.status}
                            options={statusOptions}
                            onChange={(status) => update({ status })}
                        />
                    </ListToolbar>

                    {users.data.length === 0 ? (
                        <EmptyState
                            icon={hasFilters ? undefined : Users}
                            title={
                                hasFilters
                                    ? 'Nenhum utilizador encontrado'
                                    : 'Ainda não existem utilizadores'
                            }
                            description={
                                hasFilters
                                    ? 'Ajuste a pesquisa ou os filtros.'
                                    : undefined
                            }
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <SortableHeader
                                        column="name"
                                        label="Nome"
                                        {...sort}
                                    />
                                    <TableHead className="hidden md:table-cell">
                                        Papel
                                    </TableHead>
                                    <TableHead className="hidden lg:table-cell">
                                        Delegações
                                    </TableHead>
                                    <SortableHeader
                                        column="last_login_at"
                                        label="Último acesso"
                                        className="hidden xl:table-cell"
                                        {...sort}
                                    />
                                    <TableHead>Estado</TableHead>
                                    <TableHead className="w-12">
                                        <span className="sr-only">Acções</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {users.data.map((user) => (
                                    <TableRow key={user.id}>
                                        <TableCell>
                                            <div className="flex items-center gap-1.5 font-medium">
                                                {user.name}
                                                {user.mfa_enabled && (
                                                    <ShieldCheck
                                                        className="size-3.5 text-success"
                                                        aria-label="Autenticação em dois passos activa"
                                                    />
                                                )}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {user.email}
                                            </div>
                                            <div className="text-xs text-muted-foreground md:hidden">
                                                {user.role_label}
                                            </div>
                                        </TableCell>
                                        <TableCell className="hidden md:table-cell">
                                            {user.role_label ?? '—'}
                                        </TableCell>
                                        <TableCell className="hidden max-w-64 lg:table-cell">
                                            {user.is_global ? (
                                                <span className="text-muted-foreground">
                                                    Todas
                                                </span>
                                            ) : (
                                                <span className="line-clamp-2">
                                                    {user.branches
                                                        ?.map((b) => b.name)
                                                        .join(', ') || '—'}
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell className="hidden text-sm text-muted-foreground xl:table-cell">
                                            {formatDateTime(user.last_login_at)}
                                        </TableCell>
                                        <TableCell>
                                            {!user.is_active ? (
                                                <StatusBadge tone="neutral">
                                                    Inactivo
                                                </StatusBadge>
                                            ) : user.invitation_pending ? (
                                                <StatusBadge tone="warning">
                                                    Convite pendente
                                                </StatusBadge>
                                            ) : (
                                                <StatusBadge tone="success">
                                                    Activo
                                                </StatusBadge>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {user.can.update && (
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger
                                                        asChild
                                                    >
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={`Acções para ${user.name}`}
                                                        >
                                                            <MoreHorizontal />
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end">
                                                        <DropdownMenuItem
                                                            asChild
                                                        >
                                                            <Link
                                                                href={usersRoutes.edit(
                                                                    user.id,
                                                                )}
                                                            >
                                                                <Pencil />{' '}
                                                                Editar
                                                            </Link>
                                                        </DropdownMenuItem>
                                                        {user.can
                                                            .manage_access &&
                                                            user.invitation_pending &&
                                                            user.is_active && (
                                                                <DropdownMenuItem
                                                                    onSelect={() =>
                                                                        resendInvitation(
                                                                            user,
                                                                        )
                                                                    }
                                                                >
                                                                    <Mail />{' '}
                                                                    Reenviar
                                                                    convite
                                                                </DropdownMenuItem>
                                                            )}
                                                        {user.can
                                                            .manage_access && (
                                                            <DropdownMenuItem
                                                                onSelect={() =>
                                                                    setToggling(
                                                                        user,
                                                                    )
                                                                }
                                                            >
                                                                <Power />{' '}
                                                                {user.is_active
                                                                    ? 'Desactivar'
                                                                    : 'Activar'}
                                                            </DropdownMenuItem>
                                                        )}
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}

                    <Pagination data={users} />
                </div>
            </div>

            <ConfirmDialog
                open={toggling !== null}
                onOpenChange={(open) => !open && setToggling(null)}
                title={
                    toggling?.is_active
                        ? 'Desactivar utilizador?'
                        : 'Activar utilizador?'
                }
                description={
                    toggling?.is_active
                        ? `${toggling.name} perde o acesso imediatamente e as sessões abertas são terminadas. O histórico mantém-se.`
                        : `${toggling?.name ?? ''} volta a poder aceder ao sistema.`
                }
                confirmLabel={toggling?.is_active ? 'Desactivar' : 'Activar'}
                destructive={toggling?.is_active}
                processing={processing}
                onConfirm={confirmToggle}
            />
        </>
    );
}

UsersIndex.layout = {
    breadcrumbs: [{ title: 'Utilizadores', href: usersRoutes.index() }],
};

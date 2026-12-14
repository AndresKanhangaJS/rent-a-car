import { Head, Link, router } from '@inertiajs/react';
import { Building2, MoreHorizontal, Pencil, Plus, Power } from 'lucide-react';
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
import branchesRoutes from '@/routes/admin/branches';
import type { ListFilters, Option, Paginated } from '@/types';
import type { Branch } from './types';

type Filters = ListFilters & { status: string; province: string };

const statusOptions: Option[] = [
    { value: 'active', label: 'Activas' },
    { value: 'inactive', label: 'Inactivas' },
];

export default function BranchesIndex({
    branches,
    filters: initialFilters,
    provinces,
    can,
}: {
    branches: Paginated<Branch>;
    filters: Filters;
    provinces: Option[];
    can: { create: boolean };
}) {
    const { filters, update, sortBy, isLoading } = useListFilters(
        branchesRoutes.index().url,
        initialFilters,
    );
    const [toggling, setToggling] = useState<Branch | null>(null);
    const [processing, setProcessing] = useState(false);
    const hasFilters =
        filters.search !== '' ||
        filters.status !== '' ||
        filters.province !== '';

    const confirmToggle = () => {
        if (!toggling) {
            return;
        }

        router.patch(
            branchesRoutes.status(toggling.id).url,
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

    return (
        <>
            <Head title="Delegações" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Delegações"
                    description="Polos e delegações da empresa."
                    actions={
                        can.create && (
                            <Button asChild>
                                <Link href={branchesRoutes.create()}>
                                    <Plus /> Nova delegação
                                </Link>
                            </Button>
                        )
                    }
                />

                <div className="rounded-xl border bg-card">
                    <ListToolbar
                        search={filters.search}
                        onSearch={(search) => update({ search }, true)}
                        placeholder="Pesquisar por código, nome ou município"
                        isLoading={isLoading}
                    >
                        <FilterSelect
                            label="Estado"
                            allLabel="Todos os estados"
                            value={filters.status}
                            options={statusOptions}
                            onChange={(status) => update({ status })}
                        />
                        <FilterSelect
                            label="Província"
                            allLabel="Todas as províncias"
                            value={filters.province}
                            options={provinces}
                            onChange={(province) => update({ province })}
                        />
                    </ListToolbar>

                    {branches.data.length === 0 ? (
                        <EmptyState
                            icon={hasFilters ? undefined : Building2}
                            title={
                                hasFilters
                                    ? 'Nenhuma delegação encontrada'
                                    : 'Ainda não existem delegações'
                            }
                            description={
                                hasFilters
                                    ? 'Ajuste a pesquisa ou os filtros.'
                                    : 'Crie a primeira delegação para começar a operar.'
                            }
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <SortableHeader
                                        column="code"
                                        label="Código"
                                        {...sortProps(filters, sortBy)}
                                    />
                                    <SortableHeader
                                        column="name"
                                        label="Nome"
                                        {...sortProps(filters, sortBy)}
                                    />
                                    <SortableHeader
                                        column="province"
                                        label="Província"
                                        className="hidden md:table-cell"
                                        {...sortProps(filters, sortBy)}
                                    />
                                    <TableHead className="hidden lg:table-cell">
                                        Utilizadores
                                    </TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead className="w-12">
                                        <span className="sr-only">Acções</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {branches.data.map((branch) => (
                                    <TableRow key={branch.id}>
                                        <TableCell className="font-mono text-xs font-medium">
                                            {branch.code}
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex items-center gap-2">
                                                <span className="font-medium">
                                                    {branch.name}
                                                </span>
                                                {branch.is_headquarters && (
                                                    <StatusBadge tone="neutral">
                                                        Sede
                                                    </StatusBadge>
                                                )}
                                            </div>
                                            <div className="text-xs text-muted-foreground md:hidden">
                                                {branch.province_label}
                                            </div>
                                        </TableCell>
                                        <TableCell className="hidden md:table-cell">
                                            {branch.province_label}
                                            {branch.municipality && (
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    · {branch.municipality}
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell className="hidden tabular-nums lg:table-cell">
                                            {branch.users_count ?? 0}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                tone={
                                                    branch.is_active
                                                        ? 'success'
                                                        : 'neutral'
                                                }
                                            >
                                                {branch.is_active
                                                    ? 'Activa'
                                                    : 'Inactiva'}
                                            </StatusBadge>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {branch.can.update && (
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger
                                                        asChild
                                                    >
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={`Acções para ${branch.name}`}
                                                        >
                                                            <MoreHorizontal />
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end">
                                                        <DropdownMenuItem
                                                            asChild
                                                        >
                                                            <Link
                                                                href={branchesRoutes.edit(
                                                                    branch.id,
                                                                )}
                                                            >
                                                                <Pencil />{' '}
                                                                Editar
                                                            </Link>
                                                        </DropdownMenuItem>
                                                        <DropdownMenuItem
                                                            onSelect={() =>
                                                                setToggling(
                                                                    branch,
                                                                )
                                                            }
                                                        >
                                                            <Power />{' '}
                                                            {branch.is_active
                                                                ? 'Desactivar'
                                                                : 'Activar'}
                                                        </DropdownMenuItem>
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}

                    <Pagination data={branches} />
                </div>
            </div>

            <ConfirmDialog
                open={toggling !== null}
                onOpenChange={(open) => !open && setToggling(null)}
                title={
                    toggling?.is_active
                        ? 'Desactivar delegação?'
                        : 'Activar delegação?'
                }
                description={
                    toggling?.is_active
                        ? `A delegação ${toggling.name} deixa de estar disponível para novas operações. O histórico mantém-se.`
                        : `A delegação ${toggling?.name ?? ''} volta a estar disponível.`
                }
                confirmLabel={toggling?.is_active ? 'Desactivar' : 'Activar'}
                destructive={toggling?.is_active}
                processing={processing}
                onConfirm={confirmToggle}
            />
        </>
    );
}

function sortProps(filters: ListFilters, onSort: (column: string) => void) {
    return { sort: filters.sort, direction: filters.direction, onSort };
}

BranchesIndex.layout = {
    breadcrumbs: [{ title: 'Delegações', href: branchesRoutes.index() }],
};

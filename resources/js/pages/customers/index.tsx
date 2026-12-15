import { Head, Link } from '@inertiajs/react';
import { Plus, Users } from 'lucide-react';
import { EmptyState } from '@/components/data-table/empty-state';
import { FilterSelect } from '@/components/data-table/filter-select';
import { ListToolbar } from '@/components/data-table/list-toolbar';
import { Pagination } from '@/components/data-table/pagination';
import { SortableHeader } from '@/components/data-table/sortable-header';
import { ImportDialog } from '@/components/import-dialog';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useListFilters } from '@/hooks/use-list-filters';
import customersRoutes from '@/routes/customers';
import type { ListFilters, Option, Paginated } from '@/types';
import { expiryLabel, statusTone } from './types';
import type { Customer } from './types';

type Filters = ListFilters & { branch: string; type: string; status: string };

export default function CustomersIndex({
    customers,
    filters: initialFilters,
    options,
    can,
}: {
    customers: Paginated<Customer>;
    filters: Filters;
    options: { branches: Option[]; types: Option[]; statuses: Option[] };
    can: { create: boolean; import: boolean };
}) {
    const { filters, update, sortBy, isLoading } = useListFilters(
        customersRoutes.index().url,
        initialFilters,
    );
    const sort = {
        sort: filters.sort,
        direction: filters.direction,
        onSort: sortBy,
    };
    const hasFilters =
        filters.search !== '' || filters.type !== '' || filters.status !== '';

    return (
        <>
            <Head title="Clientes" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Clientes"
                    description="Particulares e empresas da delegação."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {can.import && (
                                <ImportDialog
                                    type="customers.customers"
                                    label="Clientes"
                                />
                            )}
                            {can.create && (
                                <Button asChild>
                                    <Link href={customersRoutes.create()}>
                                        <Plus /> Novo cliente
                                    </Link>
                                </Button>
                            )}
                        </div>
                    }
                />

                <div className="rounded-xl border bg-card">
                    <ListToolbar
                        search={filters.search}
                        onSearch={(search) => update({ search }, true)}
                        placeholder="Nome, documento, NIF, telefone ou email"
                        isLoading={isLoading}
                    >
                        {options.branches.length > 1 && (
                            <FilterSelect
                                label="Delegação"
                                allLabel="Todas as delegações"
                                value={filters.branch}
                                options={options.branches}
                                onChange={(branch) => update({ branch })}
                            />
                        )}
                        <FilterSelect
                            label="Tipo"
                            allLabel="Todos os tipos"
                            value={filters.type}
                            options={options.types}
                            onChange={(type) => update({ type })}
                        />
                        <FilterSelect
                            label="Estado"
                            allLabel="Todos os estados"
                            value={filters.status}
                            options={options.statuses}
                            onChange={(status) => update({ status })}
                        />
                    </ListToolbar>

                    {customers.data.length === 0 ? (
                        <EmptyState
                            icon={hasFilters ? undefined : Users}
                            title={
                                hasFilters
                                    ? 'Nenhum cliente encontrado'
                                    : 'Ainda não existem clientes'
                            }
                            description={
                                hasFilters
                                    ? 'Ajuste a pesquisa ou os filtros.'
                                    : 'Registe um cliente ou importe-os a partir de um ficheiro.'
                            }
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <SortableHeader
                                        column="name"
                                        label="Cliente"
                                        {...sort}
                                    />
                                    <TableHead className="hidden md:table-cell">
                                        Documento / NIF
                                    </TableHead>
                                    <TableHead className="hidden sm:table-cell">
                                        Telefone
                                    </TableHead>
                                    <TableHead className="hidden lg:table-cell">
                                        Delegação
                                    </TableHead>
                                    <TableHead>Estado</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {customers.data.map((c) => {
                                    const expiry =
                                        c.individual?.id_document_expiry;

                                    return (
                                        <TableRow key={c.id}>
                                            <TableCell>
                                                <Link
                                                    href={customersRoutes.show(
                                                        c.id,
                                                    )}
                                                    className="font-medium underline-offset-4 hover:underline"
                                                >
                                                    {c.name}
                                                </Link>
                                                <div className="text-xs text-muted-foreground">
                                                    {c.type_label}
                                                </div>
                                            </TableCell>
                                            <TableCell className="hidden md:table-cell">
                                                <span className="font-mono text-xs">
                                                    {c.individual
                                                        ?.id_document_number ??
                                                        c.nif ??
                                                        '—'}
                                                </span>
                                                {expiry && (
                                                    <StatusBadge
                                                        tone={
                                                            expiry === 'expired'
                                                                ? 'danger'
                                                                : 'warning'
                                                        }
                                                        className="ml-2"
                                                    >
                                                        {expiryLabel[expiry]}
                                                    </StatusBadge>
                                                )}
                                            </TableCell>
                                            <TableCell className="hidden text-sm sm:table-cell">
                                                {c.phone}
                                            </TableCell>
                                            <TableCell className="hidden lg:table-cell">
                                                {c.branch?.name}
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    tone={statusTone[c.status]}
                                                >
                                                    {c.status_label}
                                                </StatusBadge>
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    )}

                    <Pagination data={customers} />
                </div>
            </div>
        </>
    );
}

CustomersIndex.layout = {
    breadcrumbs: [{ title: 'Clientes', href: customersRoutes.index() }],
};

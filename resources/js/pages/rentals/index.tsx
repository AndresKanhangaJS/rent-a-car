import { Head, Link } from '@inertiajs/react';
import { FileText, Plus } from 'lucide-react';
import { EmptyState } from '@/components/data-table/empty-state';
import { FilterSelect } from '@/components/data-table/filter-select';
import { ListToolbar } from '@/components/data-table/list-toolbar';
import { Pagination } from '@/components/data-table/pagination';
import { SortableHeader } from '@/components/data-table/sortable-header';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useListFilters } from '@/hooks/use-list-filters';
import { formatDateTime, formatMoney } from '@/lib/format';
import rentalsRoutes from '@/routes/rentals';
import type { ListFilters, Option, Paginated } from '@/types';
import { statusTone } from './types';
import type { ContractStatus } from './types';

type Row = {
    id: number;
    number: string;
    status: ContractStatus;
    status_label: string;
    late: boolean;
    customer: string;
    vehicle: string | null;
    branch: string;
    return_branch: string;
    checked_out_at: string | null;
    expected_return_at: string;
    total: number | null;
    currency: string | null;
};

type Filters = ListFilters & { branch: string; status: string; late: string };

export default function RentalsIndex({
    contracts,
    filters: initialFilters,
    options,
    decimals,
    can,
}: {
    contracts: Paginated<Row>;
    filters: Filters;
    options: { branches: Option[]; statuses: Option[] };
    decimals: Record<string, number>;
    can: { create: boolean };
}) {
    const { filters, update, sortBy, isLoading } = useListFilters(
        rentalsRoutes.index().url,
        initialFilters,
    );
    const sort = {
        sort: filters.sort,
        direction: filters.direction,
        onSort: sortBy,
    };
    const hasFilters =
        filters.search !== '' ||
        filters.status !== '' ||
        filters.branch !== '' ||
        filters.late !== '';

    return (
        <>
            <Head title="Contratos" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Contratos"
                    description="Contratos de aluguer: entrega, devolução e fecho."
                    actions={
                        can.create && (
                            <Button asChild>
                                <Link href={rentalsRoutes.create()}>
                                    <Plus /> Contrato sem reserva
                                </Link>
                            </Button>
                        )
                    }
                />

                <div className="rounded-xl border bg-card">
                    <ListToolbar
                        search={filters.search}
                        onSearch={(search) => update({ search }, true)}
                        placeholder="Número, cliente ou matrícula"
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
                            label="Estado"
                            allLabel="Todos os estados"
                            value={filters.status}
                            options={options.statuses}
                            onChange={(status) => update({ status })}
                        />
                        <label className="flex items-center gap-2 text-sm whitespace-nowrap">
                            <Checkbox
                                checked={filters.late !== ''}
                                onCheckedChange={(c) =>
                                    update({ late: c === true ? '1' : '' })
                                }
                            />
                            Só atrasados
                        </label>
                    </ListToolbar>

                    {contracts.data.length === 0 ? (
                        <EmptyState
                            icon={hasFilters ? undefined : FileText}
                            title={
                                hasFilters
                                    ? 'Nenhum contrato encontrado'
                                    : 'Ainda não existem contratos'
                            }
                            description={
                                hasFilters
                                    ? 'Ajuste a pesquisa ou os filtros.'
                                    : 'Os contratos abrem-se a partir de uma reserva confirmada ou ao balcão.'
                            }
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <SortableHeader
                                        column="number"
                                        label="Contrato"
                                        {...sort}
                                    />
                                    <TableHead>Cliente</TableHead>
                                    <TableHead className="hidden lg:table-cell">
                                        Viatura
                                    </TableHead>
                                    <SortableHeader
                                        column="checked_out_at"
                                        label="Entrega"
                                        {...sort}
                                    />
                                    <SortableHeader
                                        column="expected_return_at"
                                        label="Devolução prevista"
                                        {...sort}
                                    />
                                    <TableHead className="hidden text-right sm:table-cell">
                                        Total
                                    </TableHead>
                                    <TableHead>Estado</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {contracts.data.map((c) => (
                                    <TableRow key={c.id}>
                                        <TableCell>
                                            <Link
                                                href={rentalsRoutes.show(c.id)}
                                                className="font-mono text-sm font-medium underline-offset-4 hover:underline"
                                            >
                                                {c.number}
                                            </Link>
                                            <div className="text-xs text-muted-foreground">
                                                {c.branch}
                                                {c.return_branch !== c.branch &&
                                                    ` para ${c.return_branch}`}
                                            </div>
                                        </TableCell>
                                        <TableCell>{c.customer}</TableCell>
                                        <TableCell className="hidden text-sm lg:table-cell">
                                            {c.vehicle ?? '-'}
                                        </TableCell>
                                        <TableCell className="text-sm">
                                            {formatDateTime(c.checked_out_at)}
                                        </TableCell>
                                        <TableCell className="text-sm">
                                            {formatDateTime(
                                                c.expected_return_at,
                                            )}
                                        </TableCell>
                                        <TableCell className="hidden text-right text-sm tabular-nums sm:table-cell">
                                            {c.total !== null && c.currency
                                                ? formatMoney(
                                                      c.total,
                                                      c.currency,
                                                      decimals[c.currency] ?? 2,
                                                  )
                                                : '-'}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                tone={
                                                    c.late
                                                        ? 'danger'
                                                        : statusTone[c.status]
                                                }
                                            >
                                                {c.late
                                                    ? 'Atrasado'
                                                    : c.status_label}
                                            </StatusBadge>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}

                    <Pagination data={contracts} />
                </div>
            </div>
        </>
    );
}

RentalsIndex.layout = {
    breadcrumbs: [{ title: 'Contratos', href: rentalsRoutes.index() }],
};

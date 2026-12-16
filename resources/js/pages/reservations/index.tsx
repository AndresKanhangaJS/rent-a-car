import { Head, Link } from '@inertiajs/react';
import { CalendarCheck, Plus } from 'lucide-react';
import { EmptyState } from '@/components/data-table/empty-state';
import { FilterSelect } from '@/components/data-table/filter-select';
import { ListToolbar } from '@/components/data-table/list-toolbar';
import { Pagination } from '@/components/data-table/pagination';
import { SortableHeader } from '@/components/data-table/sortable-header';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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
import reservationsRoutes from '@/routes/reservations';
import type { ListFilters, Option, Paginated } from '@/types';
import { statusTone } from './types';
import type { ReservationStatus } from './types';

type Row = {
    id: number;
    number: string;
    status: ReservationStatus;
    status_label: string;
    customer: string;
    category: string;
    branch: string;
    pickup_at: string;
    return_at: string;
    total: number;
    currency: string;
    pending_expired: boolean;
};

type Filters = ListFilters & {
    branch: string;
    status: string;
    from: string;
    to: string;
};

export default function ReservationsIndex({
    reservations,
    filters: initialFilters,
    options,
    decimals,
    can,
}: {
    reservations: Paginated<Row>;
    filters: Filters;
    options: { branches: Option[]; statuses: Option[] };
    decimals: Record<string, number>;
    can: { create: boolean };
}) {
    const { filters, update, sortBy, isLoading } = useListFilters(
        reservationsRoutes.index().url,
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
        filters.from !== '' ||
        filters.to !== '';

    return (
        <>
            <Head title="Reservas" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Reservas"
                    description="Reservas por categoria, modelo ou viatura, com disponibilidade garantida."
                    actions={
                        can.create && (
                            <Button asChild>
                                <Link href={reservationsRoutes.create()}>
                                    <Plus /> Nova reserva
                                </Link>
                            </Button>
                        )
                    }
                />

                <div className="rounded-xl border bg-card">
                    <ListToolbar
                        search={filters.search}
                        onSearch={(search) => update({ search }, true)}
                        placeholder="Número, cliente ou NIF"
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
                        <Input
                            type="date"
                            aria-label="Levantamento desde"
                            className="w-full sm:w-40"
                            value={filters.from}
                            onChange={(e) => update({ from: e.target.value })}
                        />
                        <Input
                            type="date"
                            aria-label="Levantamento até"
                            className="w-full sm:w-40"
                            value={filters.to}
                            onChange={(e) => update({ to: e.target.value })}
                        />
                    </ListToolbar>

                    {reservations.data.length === 0 ? (
                        <EmptyState
                            icon={hasFilters ? undefined : CalendarCheck}
                            title={
                                hasFilters
                                    ? 'Nenhuma reserva encontrada'
                                    : 'Ainda não existem reservas'
                            }
                            description={
                                hasFilters
                                    ? 'Ajuste a pesquisa ou os filtros.'
                                    : 'Crie a primeira reserva a partir do balcão.'
                            }
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <SortableHeader
                                        column="number"
                                        label="Reserva"
                                        {...sort}
                                    />
                                    <TableHead>Cliente</TableHead>
                                    <SortableHeader
                                        column="pickup_at"
                                        label="Levantamento"
                                        {...sort}
                                    />
                                    <TableHead className="hidden md:table-cell">
                                        Devolução
                                    </TableHead>
                                    <TableHead className="hidden lg:table-cell">
                                        Categoria
                                    </TableHead>
                                    <TableHead className="hidden text-right sm:table-cell">
                                        Total
                                    </TableHead>
                                    <TableHead>Estado</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {reservations.data.map((r) => (
                                    <TableRow key={r.id}>
                                        <TableCell>
                                            <Link
                                                href={reservationsRoutes.show(
                                                    r.id,
                                                )}
                                                className="font-mono text-sm font-medium underline-offset-4 hover:underline"
                                            >
                                                {r.number}
                                            </Link>
                                            <div className="text-xs text-muted-foreground">
                                                {r.branch}
                                            </div>
                                        </TableCell>
                                        <TableCell>{r.customer}</TableCell>
                                        <TableCell className="text-sm">
                                            {formatDateTime(r.pickup_at)}
                                        </TableCell>
                                        <TableCell className="hidden text-sm md:table-cell">
                                            {formatDateTime(r.return_at)}
                                        </TableCell>
                                        <TableCell className="hidden text-sm lg:table-cell">
                                            {r.category}
                                        </TableCell>
                                        <TableCell className="hidden text-right text-sm tabular-nums sm:table-cell">
                                            {formatMoney(
                                                r.total,
                                                r.currency,
                                                decimals[r.currency] ?? 2,
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                tone={
                                                    r.pending_expired
                                                        ? 'neutral'
                                                        : statusTone[r.status]
                                                }
                                            >
                                                {r.pending_expired
                                                    ? 'Expirada'
                                                    : r.status_label}
                                            </StatusBadge>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}

                    <Pagination data={reservations} />
                </div>
            </div>
        </>
    );
}

ReservationsIndex.layout = {
    breadcrumbs: [{ title: 'Reservas', href: reservationsRoutes.index() }],
};

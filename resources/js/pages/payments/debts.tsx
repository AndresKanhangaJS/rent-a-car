import { Head, Link } from '@inertiajs/react';
import { CircleCheck } from 'lucide-react';
import { EmptyState } from '@/components/data-table/empty-state';
import { FilterSelect } from '@/components/data-table/filter-select';
import { ListToolbar } from '@/components/data-table/list-toolbar';
import { Pagination } from '@/components/data-table/pagination';
import { SortableHeader } from '@/components/data-table/sortable-header';
import { PageHeader } from '@/components/page-header';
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
import { formatDateTime, formatMoney } from '@/lib/format';
import paymentsRoutes from '@/routes/payments';
import type { ListFilters, Option, Paginated } from '@/types';
import type { AccountSummary } from './types';

type Row = AccountSummary & {
    branch: string;
    customer: string;
    updated_at: string | null;
};

type Filters = ListFilters & { branch: string };

/** RF-11: contratos fechados e penalizações com saldo em dívida. */
export default function PaymentDebts({
    accounts,
    filters: initialFilters,
    options,
    decimals,
}: {
    accounts: Paginated<Row>;
    filters: Filters;
    options: { branches: Option[] };
    decimals: Record<string, number>;
}) {
    const { filters, update, sortBy, isLoading } = useListFilters(
        paymentsRoutes.debts().url,
        initialFilters,
    );
    const sort = {
        sort: filters.sort,
        direction: filters.direction,
        onSort: sortBy,
    };
    const hasFilters = filters.search !== '' || filters.branch !== '';

    return (
        <>
            <Head title="Valores em dívida" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Valores em dívida"
                    description="Documentos terminados com saldo por pagar."
                    actions={
                        <Button variant="outline" asChild>
                            <Link href={paymentsRoutes.index()}>
                                Movimentos do dia
                            </Link>
                        </Button>
                    }
                />

                <div className="rounded-xl border bg-card">
                    <ListToolbar
                        search={filters.search}
                        onSearch={(search) => update({ search }, true)}
                        placeholder="Número ou cliente"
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
                    </ListToolbar>

                    {accounts.data.length === 0 ? (
                        <EmptyState
                            icon={hasFilters ? undefined : CircleCheck}
                            title={
                                hasFilters
                                    ? 'Nenhum documento encontrado'
                                    : 'Sem valores em dívida'
                            }
                            description={
                                hasFilters
                                    ? 'Ajuste a pesquisa ou os filtros.'
                                    : 'Todos os documentos terminados estão liquidados.'
                            }
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <SortableHeader
                                        column="number"
                                        label="Documento"
                                        {...sort}
                                    />
                                    <TableHead>Cliente</TableHead>
                                    <TableHead className="hidden text-right md:table-cell">
                                        Valor devido
                                    </TableHead>
                                    <SortableHeader
                                        column="balance"
                                        label="Em dívida"
                                        className="text-right"
                                        {...sort}
                                    />
                                    <SortableHeader
                                        column="updated_at"
                                        label="Actualizado"
                                        {...sort}
                                    />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {accounts.data.map((a) => {
                                    const d = decimals[a.currency] ?? 2;

                                    return (
                                        <TableRow key={a.id}>
                                            <TableCell>
                                                <Link
                                                    href={paymentsRoutes.accounts.show(
                                                        a.id,
                                                    )}
                                                    className="font-mono text-sm font-medium underline-offset-4 hover:underline"
                                                >
                                                    {a.number}
                                                </Link>
                                                <div className="text-xs text-muted-foreground">
                                                    {a.kind_label}, {a.branch}
                                                </div>
                                            </TableCell>
                                            <TableCell>{a.customer}</TableCell>
                                            <TableCell className="hidden text-right text-sm tabular-nums md:table-cell">
                                                {formatMoney(
                                                    a.amount,
                                                    a.currency,
                                                    d,
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right text-sm font-medium tabular-nums">
                                                {formatMoney(
                                                    a.balance,
                                                    a.currency,
                                                    d,
                                                )}
                                            </TableCell>
                                            <TableCell className="text-sm">
                                                {formatDateTime(a.updated_at)}
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    )}
                    <Pagination data={accounts} />
                </div>
            </div>
        </>
    );
}

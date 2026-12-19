import { Head, Link } from '@inertiajs/react';
import { HandCoins, Printer } from 'lucide-react';
import PaymentController from '@/actions/App/Modules/Payments/Http/Controllers/PaymentController';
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
import paymentsRoutes from '@/routes/payments';
import type { ListFilters, Option, Paginated } from '@/types';
import type { EntryRow } from './types';
import { entryTone, signedMoney } from './types';

type Row = EntryRow & {
    customer: string;
    document: string;
    account_id: number;
};

type Total = {
    method: string;
    currency: string;
    received: number;
    paid_out: number;
    net: number;
};

type Filters = ListFilters & {
    branch: string;
    date: string;
    method: string;
    type: string;
    user: string;
};

/** RF-10 / Y12: movimentos do dia por delegação, para conferir numerário e TPA. */
export default function PaymentsIndex({
    entries,
    totals,
    filters: initialFilters,
    options,
    decimals,
}: {
    entries: Paginated<Row>;
    totals: Total[];
    filters: Filters;
    options: {
        branches: Option[];
        methods: Option[];
        types: Option[];
        users: Option[];
    };
    decimals: Record<string, number>;
}) {
    const { filters, update, sortBy, isLoading } = useListFilters(
        paymentsRoutes.index().url,
        initialFilters,
    );
    const sort = {
        sort: filters.sort,
        direction: filters.direction,
        onSort: sortBy,
    };
    const money = (v: number, c: string) => formatMoney(v, c, decimals[c] ?? 2);

    return (
        <>
            <Head title="Pagamentos" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Pagamentos"
                    description="Movimentos do dia por delegação, forma e utilizador."
                    actions={
                        <Button variant="outline" asChild>
                            <Link href={paymentsRoutes.debts()}>
                                Valores em dívida
                            </Link>
                        </Button>
                    }
                />

                <section className="rounded-xl border bg-card">
                    <h2 className="p-4 font-medium md:px-6">
                        Totais do dia (movimentos válidos)
                    </h2>
                    {totals.length === 0 ? (
                        <p className="px-4 pb-6 text-sm text-muted-foreground md:px-6">
                            Sem movimentos neste dia.
                        </p>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Forma</TableHead>
                                    <TableHead className="text-right">
                                        Entradas
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Saídas
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Líquido
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {totals.map((t) => (
                                    <TableRow key={`${t.method}-${t.currency}`}>
                                        <TableCell>{t.method}</TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {money(t.received, t.currency)}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {money(t.paid_out, t.currency)}
                                        </TableCell>
                                        <TableCell className="text-right font-medium tabular-nums">
                                            {money(t.net, t.currency)}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </section>

                <div className="rounded-xl border bg-card">
                    <ListToolbar
                        search={filters.search}
                        onSearch={(search) => update({ search }, true)}
                        placeholder="Número ou referência"
                        isLoading={isLoading}
                    >
                        <Input
                            type="date"
                            aria-label="Dia"
                            className="w-auto"
                            value={filters.date}
                            onChange={(e) => update({ date: e.target.value })}
                        />
                        {options.branches.length > 1 && (
                            <FilterSelect
                                label="Delegação"
                                allLabel="Delegação activa"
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
                            label="Forma"
                            allLabel="Todas as formas"
                            value={filters.method}
                            options={options.methods}
                            onChange={(method) => update({ method })}
                        />
                        {options.users.length > 0 && (
                            <FilterSelect
                                label="Utilizador"
                                allLabel="Todos os utilizadores"
                                value={filters.user}
                                options={options.users}
                                onChange={(user) => update({ user })}
                            />
                        )}
                    </ListToolbar>

                    {entries.data.length === 0 ? (
                        <EmptyState
                            icon={HandCoins}
                            title="Sem movimentos"
                            description="Os pagamentos registam-se a partir do contrato ou da reserva."
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <SortableHeader
                                        column="number"
                                        label="Número"
                                        {...sort}
                                    />
                                    <TableHead>Documento</TableHead>
                                    <TableHead>Tipo</TableHead>
                                    <TableHead className="hidden md:table-cell">
                                        Forma
                                    </TableHead>
                                    <SortableHeader
                                        column="received_at"
                                        label="Hora"
                                        {...sort}
                                    />
                                    <SortableHeader
                                        column="amount"
                                        label="Valor"
                                        className="text-right"
                                        {...sort}
                                    />
                                    <TableHead />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {entries.data.map((e) => (
                                    <TableRow
                                        key={e.id}
                                        className={
                                            e.status === 'voided'
                                                ? 'text-muted-foreground'
                                                : undefined
                                        }
                                    >
                                        <TableCell className="font-mono text-sm">
                                            {e.number}
                                            <div className="font-sans text-xs text-muted-foreground">
                                                {e.created_by}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <Link
                                                href={paymentsRoutes.accounts.show(
                                                    e.account_id,
                                                )}
                                                className="font-mono text-sm underline-offset-4 hover:underline"
                                            >
                                                {e.document}
                                            </Link>
                                            <div className="text-xs text-muted-foreground">
                                                {e.customer}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                tone={
                                                    e.status === 'voided'
                                                        ? 'neutral'
                                                        : entryTone[e.type]
                                                }
                                            >
                                                {e.status === 'voided'
                                                    ? `${e.type_label} (anulado)`
                                                    : e.type_label}
                                            </StatusBadge>
                                        </TableCell>
                                        <TableCell className="hidden text-sm md:table-cell">
                                            {e.method ?? '-'}
                                            {e.reference && (
                                                <div className="text-xs text-muted-foreground">
                                                    {e.reference}
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-sm">
                                            {formatDateTime(e.received_at)}
                                        </TableCell>
                                        <TableCell className="text-right text-sm tabular-nums">
                                            {signedMoney(e, decimals)}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                asChild
                                            >
                                                <a
                                                    href={
                                                        PaymentController.print(
                                                            e.id,
                                                        ).url
                                                    }
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    aria-label="Imprimir comprovativo"
                                                >
                                                    <Printer />
                                                </a>
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                    <Pagination data={entries} />
                </div>
            </div>
        </>
    );
}

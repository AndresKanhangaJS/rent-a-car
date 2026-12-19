import { Head, Link } from '@inertiajs/react';
import { FileText, Printer } from 'lucide-react';
import BillingController from '@/actions/App/Modules/Billing/Http/Controllers/BillingController';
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
import billingRoutes from '@/routes/billing';
import type { ListFilters, Option, Paginated } from '@/types';
import type { DocumentRow } from './types';
import { agtTone, typeTone } from './types';

type Filters = ListFilters & {
    branch: string;
    type: string;
    status: string;
    agt: string;
    from: string;
    to: string;
};

/** Spec Facturação RF-11: documentos fiscais da delegação. */
export default function BillingIndex({
    documents,
    filters: initialFilters,
    options,
    environment,
    pendingCount,
}: {
    documents: Paginated<DocumentRow>;
    filters: Filters;
    options: {
        branches: Option[];
        types: Option[];
        statuses: Option[];
        agt: Option[];
    };
    environment: string;
    pendingCount: number;
}) {
    const { filters, update, sortBy, isLoading } = useListFilters(
        billingRoutes.index().url,
        initialFilters,
    );
    const sort = {
        sort: filters.sort,
        direction: filters.direction,
        onSort: sortBy,
    };

    return (
        <>
            <Head title="Facturação" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Facturação"
                    description={`Facturas, recibos e notas de crédito. Ambiente: ${environment}.`}
                    actions={
                        <Button variant="outline" asChild>
                            <Link href={billingRoutes.pending()}>
                                A facturar manualmente
                                {pendingCount > 0 && ` (${pendingCount})`}
                            </Link>
                        </Button>
                    }
                />

                <div className="rounded-xl border bg-card">
                    <ListToolbar
                        search={filters.search}
                        onSearch={(search) => update({ search }, true)}
                        placeholder="Número, cliente ou contrato"
                        isLoading={isLoading}
                    >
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
                            label="Estado"
                            allLabel="Todos os estados"
                            value={filters.status}
                            options={options.statuses}
                            onChange={(status) => update({ status })}
                        />
                        <FilterSelect
                            label="AGT"
                            allLabel="Toda a comunicação"
                            value={filters.agt}
                            options={options.agt}
                            onChange={(agt) => update({ agt })}
                        />
                        <Input
                            type="date"
                            aria-label="Desde"
                            className="w-auto"
                            value={filters.from}
                            onChange={(e) => update({ from: e.target.value })}
                        />
                        <Input
                            type="date"
                            aria-label="Até"
                            className="w-auto"
                            value={filters.to}
                            onChange={(e) => update({ to: e.target.value })}
                        />
                    </ListToolbar>

                    {documents.data.length === 0 ? (
                        <EmptyState
                            icon={FileText}
                            title="Sem documentos"
                            description="As facturas são emitidas no fecho do contrato e os recibos quando o pagamento é registado."
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <SortableHeader
                                        column="document_no"
                                        label="Número"
                                        {...sort}
                                    />
                                    <TableHead>Cliente</TableHead>
                                    <SortableHeader
                                        column="issued_at"
                                        label="Emissão"
                                        {...sort}
                                    />
                                    <TableHead className="hidden md:table-cell">
                                        AGT
                                    </TableHead>
                                    <SortableHeader
                                        column="gross_total"
                                        label="Total"
                                        className="text-right"
                                        {...sort}
                                    />
                                    <TableHead />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {documents.data.map((d) => (
                                    <TableRow
                                        key={d.id}
                                        className={
                                            d.status === 'cancelled'
                                                ? 'text-muted-foreground'
                                                : undefined
                                        }
                                    >
                                        <TableCell>
                                            <Link
                                                href={billingRoutes.documents.show(
                                                    d.id,
                                                )}
                                                className="font-mono text-sm underline-offset-4 hover:underline"
                                            >
                                                {d.document_no}
                                            </Link>
                                            <div className="mt-1 flex gap-1">
                                                <StatusBadge
                                                    tone={
                                                        d.status === 'cancelled'
                                                            ? 'neutral'
                                                            : typeTone[d.type]
                                                    }
                                                >
                                                    {d.status === 'cancelled'
                                                        ? `${d.type_label} (anulado)`
                                                        : d.type_label}
                                                </StatusBadge>
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-sm">
                                            {d.customer}
                                            {d.source_reference && (
                                                <div className="font-mono text-xs text-muted-foreground">
                                                    {d.source_reference}
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-sm">
                                            {formatDateTime(d.issued_at)}
                                        </TableCell>
                                        <TableCell className="hidden md:table-cell">
                                            <StatusBadge
                                                tone={agtTone[d.agt_status]}
                                            >
                                                {d.agt_label}
                                            </StatusBadge>
                                        </TableCell>
                                        <TableCell className="text-right text-sm tabular-nums">
                                            {formatMoney(
                                                d.gross_total,
                                                d.currency,
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                asChild
                                            >
                                                <a
                                                    href={
                                                        BillingController.print(
                                                            d.id,
                                                        ).url
                                                    }
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    aria-label="Imprimir documento"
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
                    <Pagination data={documents} />
                </div>
            </div>
        </>
    );
}

import { Head, router } from '@inertiajs/react';
import { FileWarning } from 'lucide-react';
import { useState } from 'react';
import BillingController from '@/actions/App/Modules/Billing/Http/Controllers/BillingController';
import { EmptyState } from '@/components/data-table/empty-state';
import { FilterSelect } from '@/components/data-table/filter-select';
import { ListToolbar } from '@/components/data-table/list-toolbar';
import { Pagination } from '@/components/data-table/pagination';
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
import { formatDateTime } from '@/lib/format';
import billingRoutes from '@/routes/billing';
import type { ListFilters, Option, Paginated } from '@/types';

type Row = {
    id: number;
    source: string;
    reference: string;
    reason: string;
    created_at: string;
    updated_at: string;
};

/** Spec Facturação RF-16: o que não foi possível emitir automaticamente, com a causa. */
export default function BillingPending({
    pending,
    filters: initialFilters,
    options,
    canIssue,
}: {
    pending: Paginated<Row>;
    filters: ListFilters & { branch: string };
    options: { branches: Option[] };
    canIssue: boolean;
}) {
    const { filters, update, isLoading } = useListFilters(
        billingRoutes.pending().url,
        initialFilters,
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState<number | null>(null);

    const issue = (id: number) =>
        router.post(
            BillingController.issuePending(id).url,
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(id),
                onFinish: () => setBusy(null),
                onSuccess: () => setErrors({}),
                onError: (e) => setErrors({ [id]: e.pending ?? '' }),
            },
        );

    return (
        <>
            <Head title="A facturar manualmente" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="A facturar manualmente"
                    description="Contratos, penalizações e pagamentos que não foram facturados automaticamente. Corrija a causa e emita."
                />

                <div className="rounded-xl border bg-card">
                    <ListToolbar
                        search={filters.search}
                        onSearch={(search) => update({ search }, true)}
                        placeholder="Referência"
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
                    </ListToolbar>

                    {pending.data.length === 0 ? (
                        <EmptyState
                            icon={FileWarning}
                            title="Nada pendente"
                            description="Todos os documentos foram emitidos."
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Origem</TableHead>
                                    <TableHead>Causa</TableHead>
                                    <TableHead className="hidden md:table-cell">
                                        Desde
                                    </TableHead>
                                    <TableHead />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {pending.data.map((p) => (
                                    <TableRow key={p.id}>
                                        <TableCell>
                                            <span className="font-mono text-sm">
                                                {p.reference}
                                            </span>
                                            <div className="text-xs text-muted-foreground">
                                                {p.source}
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-sm">
                                            {p.reason}
                                            {errors[p.id] && (
                                                <div className="text-destructive">
                                                    {errors[p.id]}
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell className="hidden text-sm md:table-cell">
                                            {formatDateTime(p.created_at)}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {canIssue && (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={busy === p.id}
                                                    onClick={() => issue(p.id)}
                                                >
                                                    Emitir
                                                </Button>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                    <Pagination data={pending} />
                </div>
            </div>
        </>
    );
}

import { Head, router } from '@inertiajs/react';
import { ListOrdered, Plus, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import BillingSettingsController from '@/actions/App/Modules/Billing/Http/Controllers/BillingSettingsController';
import { EmptyState } from '@/components/data-table/empty-state';
import { FilterSelect } from '@/components/data-table/filter-select';
import { ListToolbar } from '@/components/data-table/list-toolbar';
import { Pagination } from '@/components/data-table/pagination';
import { SortableHeader } from '@/components/data-table/sortable-header';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { SimpleSelect } from '@/components/rentals/fields';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
    branch: string;
    type: string;
    type_label: string;
    code: string;
    year: number;
    status: 'requested' | 'active' | 'closed';
    status_label: string;
    last_number: number;
    last_issued_at: string | null;
};

/** Spec Facturação RF-02, RF-09: séries por delegação, tipo e ano. */
export default function BillingSeries({
    series,
    filters: initialFilters,
    options,
    environment,
}: {
    series: Paginated<Row>;
    filters: ListFilters & { branch: string };
    options: { branches: Option[]; types: Option[]; years: Option[] };
    environment: string;
}) {
    const { filters, update, sortBy, isLoading } = useListFilters(
        billingRoutes.series.index().url,
        initialFilters,
    );
    const sort = {
        sort: filters.sort,
        direction: filters.direction,
        onSort: sortBy,
    };
    const [open, setOpen] = useState(false);
    const [form, setForm] = useState({
        branch_id: '',
        document_type: 'FT',
        year: options.years[0]?.value ?? '',
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const submit = () =>
        router.post(BillingSettingsController.storeSeries().url, form, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => {
                setErrors({});
                setOpen(false);
            },
            onError: setErrors,
        });

    const verify = (id: number) =>
        router.post(
            BillingSettingsController.verify(id).url,
            {},
            { preserveScroll: true, onError: setErrors },
        );

    return (
        <>
            <Head title="Séries" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Séries"
                    description={`Uma série por delegação, tipo de documento e ano. Ambiente: ${environment}.`}
                    actions={
                        <Button onClick={() => setOpen(true)}>
                            <Plus /> Nova série
                        </Button>
                    }
                />

                <InputError message={errors.series} />

                <div className="rounded-xl border bg-card">
                    <ListToolbar
                        search={filters.search}
                        onSearch={(search) => update({ search }, true)}
                        placeholder="Código"
                        isLoading={isLoading}
                    >
                        <FilterSelect
                            label="Delegação"
                            allLabel="Todas as delegações"
                            value={filters.branch}
                            options={options.branches}
                            onChange={(branch) => update({ branch })}
                        />
                    </ListToolbar>

                    {series.data.length === 0 ? (
                        <EmptyState
                            icon={ListOrdered}
                            title="Sem séries"
                            description="Crie uma série de facturas, recibos e notas de crédito para cada delegação."
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <SortableHeader
                                        column="code"
                                        label="Série"
                                        {...sort}
                                    />
                                    <SortableHeader
                                        column="document_type"
                                        label="Tipo"
                                        {...sort}
                                    />
                                    <TableHead>Delegação</TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead className="text-right">
                                        Último n.º
                                    </TableHead>
                                    <TableHead />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {series.data.map((s) => (
                                    <TableRow key={s.id}>
                                        <TableCell className="font-mono text-sm">
                                            {s.code}
                                        </TableCell>
                                        <TableCell className="text-sm">
                                            {s.type_label}
                                        </TableCell>
                                        <TableCell className="text-sm">
                                            {s.branch}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                tone={
                                                    s.status === 'active'
                                                        ? 'success'
                                                        : s.status ===
                                                            'requested'
                                                          ? 'warning'
                                                          : 'neutral'
                                                }
                                            >
                                                {s.status_label}
                                            </StatusBadge>
                                        </TableCell>
                                        <TableCell className="text-right text-sm tabular-nums">
                                            {s.last_number}
                                            {s.last_issued_at && (
                                                <div className="text-xs text-muted-foreground">
                                                    {formatDateTime(
                                                        s.last_issued_at,
                                                    )}
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => verify(s.id)}
                                            >
                                                <ShieldCheck /> Verificar
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                    <Pagination data={series} />
                </div>
            </div>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Nova série</DialogTitle>
                        <DialogDescription>
                            Em homologação a série fica logo activa. Em produção
                            fica pedida até a AGT a aprovar.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-4">
                        <SimpleSelect
                            id="branch_id"
                            label="Delegação"
                            value={form.branch_id}
                            options={options.branches}
                            onChange={(branch_id) =>
                                setForm({ ...form, branch_id })
                            }
                            error={errors.branch_id}
                        />
                        <SimpleSelect
                            id="document_type"
                            label="Tipo de documento"
                            value={form.document_type}
                            options={options.types}
                            onChange={(document_type) =>
                                setForm({ ...form, document_type })
                            }
                            error={errors.document_type}
                        />
                        <SimpleSelect
                            id="year"
                            label="Ano"
                            value={form.year}
                            options={options.years}
                            onChange={(year) => setForm({ ...form, year })}
                            error={errors.year}
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Voltar
                        </Button>
                        <Button onClick={submit} disabled={processing}>
                            Criar série
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

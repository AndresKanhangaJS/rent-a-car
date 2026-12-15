import { Form, Head, Link, router } from '@inertiajs/react';
import { ArrowLeftRight } from 'lucide-react';
import { useState } from 'react';
import TransferController from '@/actions/App/Modules/Fleet/Http/Controllers/TransferController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/data-table/empty-state';
import { FilterSelect } from '@/components/data-table/filter-select';
import { ListToolbar } from '@/components/data-table/list-toolbar';
import { Pagination } from '@/components/data-table/pagination';
import { Field } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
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
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useListFilters } from '@/hooks/use-list-filters';
import { formatDate, formatDateTime, formatKm } from '@/lib/format';
import transfersRoutes from '@/routes/fleet/transfers';
import vehiclesRoutes from '@/routes/fleet/vehicles';
import type { ListFilters, Option, Paginated } from '@/types';
import { transferTone } from '../types';
import type { Transfer } from '../types';

type Filters = ListFilters & {
    status: string;
    flow: string;
    branch: string;
};

const directionOptions: Option[] = [
    { value: 'outgoing', label: 'A enviar' },
    { value: 'incoming', label: 'A receber' },
];

export default function TransfersIndex({
    transfers,
    filters: initialFilters,
    options,
}: {
    transfers: Paginated<Transfer>;
    filters: Filters;
    options: { statuses: Option[]; branches: Option[]; fuelLevels: Option[] };
}) {
    const { filters, update, isLoading } = useListFilters(
        transfersRoutes.index().url,
        initialFilters,
    );
    const [movement, setMovement] = useState<{
        transfer: Transfer;
        kind: 'dispatch' | 'receive';
    } | null>(null);
    const [cancelling, setCancelling] = useState<Transfer | null>(null);
    const [processing, setProcessing] = useState(false);

    const confirmCancel = () => {
        if (!cancelling) {
            return;
        }

        router.patch(
            transfersRoutes.cancel(cancelling.id).url,
            {},
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => {
                    setProcessing(false);
                    setCancelling(null);
                },
            },
        );
    };

    return (
        <>
            <Head title="Transferências" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Transferências"
                    description="Pedidas pela sede a partir da ficha da viatura; expedidas pela origem e recebidas pelo destino."
                />

                <div className="rounded-xl border bg-card">
                    <ListToolbar
                        search={filters.search}
                        onSearch={(search) => update({ search }, true)}
                        placeholder="Pesquisar por matrícula"
                        isLoading={isLoading}
                    >
                        <FilterSelect
                            label="Estado"
                            allLabel="Todos os estados"
                            value={filters.status}
                            options={options.statuses}
                            onChange={(status) => update({ status })}
                        />
                        {options.branches.length > 1 && (
                            <FilterSelect
                                label="Delegação"
                                allLabel="Todas as delegações"
                                value={filters.branch}
                                options={options.branches}
                                onChange={(branch) => update({ branch })}
                            />
                        )}
                        {filters.branch !== '' && (
                            <FilterSelect
                                label="Sentido"
                                allLabel="Enviar e receber"
                                value={filters.flow}
                                options={directionOptions}
                                onChange={(flow) => update({ flow })}
                            />
                        )}
                    </ListToolbar>

                    {transfers.data.length === 0 ? (
                        <EmptyState
                            icon={ArrowLeftRight}
                            title="Sem transferências"
                            description="Peça uma transferência na ficha de uma viatura disponível."
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Viatura</TableHead>
                                    <TableHead>Percurso</TableHead>
                                    <TableHead className="hidden md:table-cell">
                                        Pedida
                                    </TableHead>
                                    <TableHead className="hidden lg:table-cell">
                                        Prevista
                                    </TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead className="text-right">
                                        <span className="sr-only">Acções</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {transfers.data.map((t) => (
                                    <TableRow key={t.id}>
                                        <TableCell>
                                            {t.vehicle && (
                                                <Link
                                                    href={vehiclesRoutes.show(
                                                        t.vehicle.id,
                                                    )}
                                                    className="font-mono text-xs font-medium underline-offset-4 hover:underline"
                                                >
                                                    {t.vehicle.plate}
                                                </Link>
                                            )}
                                            <div className="text-xs text-muted-foreground">
                                                {t.vehicle?.model}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            {t.from_branch?.name} →{' '}
                                            {t.to_branch?.name}
                                            {t.dispatch_km !== null && (
                                                <div className="text-xs text-muted-foreground">
                                                    Saída{' '}
                                                    {formatKm(t.dispatch_km)}
                                                    {t.receive_km !== null &&
                                                        `, chegada com ${formatKm(t.receive_km)}`}
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell className="hidden text-sm md:table-cell">
                                            {formatDateTime(t.requested_at)}
                                        </TableCell>
                                        <TableCell className="hidden text-sm lg:table-cell">
                                            {formatDate(t.expected_on)}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                tone={transferTone[t.status]}
                                            >
                                                {t.status_label}
                                            </StatusBadge>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex justify-end gap-2">
                                                {t.can.dispatch && (
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            setMovement({
                                                                transfer: t,
                                                                kind: 'dispatch',
                                                            })
                                                        }
                                                    >
                                                        Expedir
                                                    </Button>
                                                )}
                                                {t.can.receive && (
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            setMovement({
                                                                transfer: t,
                                                                kind: 'receive',
                                                            })
                                                        }
                                                    >
                                                        Receber
                                                    </Button>
                                                )}
                                                {t.can.cancel && (
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() =>
                                                            setCancelling(t)
                                                        }
                                                    >
                                                        Cancelar
                                                    </Button>
                                                )}
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}

                    <Pagination data={transfers} />
                </div>
            </div>

            {movement && (
                <MovementDialog
                    transfer={movement.transfer}
                    kind={movement.kind}
                    fuelLevels={options.fuelLevels}
                    onClose={() => setMovement(null)}
                />
            )}

            <ConfirmDialog
                open={cancelling !== null}
                onOpenChange={(open) => !open && setCancelling(null)}
                title="Cancelar transferência?"
                description={`A transferência de ${cancelling?.vehicle?.plate ?? ''} é cancelada; a viatura fica onde está.`}
                confirmLabel="Cancelar transferência"
                destructive
                processing={processing}
                onConfirm={confirmCancel}
            />
        </>
    );
}

function MovementDialog({
    transfer,
    kind,
    fuelLevels,
    onClose,
}: {
    transfer: Transfer;
    kind: 'dispatch' | 'receive';
    fuelLevels: Option[];
    onClose: () => void;
}) {
    const dispatching = kind === 'dispatch';
    const action = dispatching
        ? TransferController.dispatch.form(transfer.id)
        : TransferController.receive.form(transfer.id);
    const minKm = dispatching
        ? (transfer.vehicle?.odometer_km ?? 0)
        : (transfer.dispatch_km ?? 0);

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {dispatching ? 'Expedir' : 'Receber'}{' '}
                        {transfer.vehicle?.plate}
                    </DialogTitle>
                    <DialogDescription>
                        {transfer.from_branch?.name} →{' '}
                        {transfer.to_branch?.name}.{' '}
                        {dispatching ? 'Saída' : 'Saída registada'}:{' '}
                        {formatKm(minKm)}.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...action}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            {errors.transfer && (
                                <p className="text-sm text-destructive">
                                    {errors.transfer}
                                </p>
                            )}
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label="Quilometragem"
                                    name="km"
                                    error={errors.km}
                                >
                                    <Input
                                        id="km"
                                        name="km"
                                        type="number"
                                        inputMode="numeric"
                                        min={minKm}
                                        defaultValue={minKm}
                                        required
                                    />
                                </Field>
                                <Field
                                    label="Combustível"
                                    name="fuel"
                                    error={errors.fuel}
                                >
                                    <Select name="fuel" required>
                                        <SelectTrigger
                                            id="fuel"
                                            className="w-full"
                                        >
                                            <SelectValue placeholder="Nível" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {fuelLevels.map((f) => (
                                                <SelectItem
                                                    key={f.value}
                                                    value={f.value}
                                                >
                                                    {f.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </Field>
                            </div>
                            {dispatching && (
                                <Field
                                    label="Motorista"
                                    name="driver_name"
                                    error={errors.driver_name}
                                    optional
                                >
                                    <Input
                                        id="driver_name"
                                        name="driver_name"
                                        maxLength={120}
                                    />
                                </Field>
                            )}
                            <DialogFooter>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    {dispatching
                                        ? 'Confirmar expedição'
                                        : 'Confirmar recepção'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

TransfersIndex.layout = {
    breadcrumbs: [{ title: 'Transferências', href: transfersRoutes.index() }],
};

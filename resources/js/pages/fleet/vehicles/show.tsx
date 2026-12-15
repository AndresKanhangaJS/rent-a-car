import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeftRight, Gauge, Pencil, RefreshCw } from 'lucide-react';
import { useState } from 'react';
import TransferController from '@/actions/App/Modules/Fleet/Http/Controllers/TransferController';
import VehicleController from '@/actions/App/Modules/Fleet/Http/Controllers/VehicleController';
import { Field } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import type { Tone } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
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
import { formatDate, formatDateTime, formatKm } from '@/lib/format';
import vehiclesRoutes from '@/routes/fleet/vehicles';
import type { Option } from '@/types';
import { transferTone } from '../types';
import type { Transfer, Vehicle, VehicleStatus } from '../types';

type StatusEntry = {
    id: number;
    from: string | null;
    to: string;
    to_colour: Tone;
    reason: string | null;
    author: string | null;
    created_at: string;
};

type OdometerEntry = {
    id: number;
    km: number;
    source: string;
    author: string | null;
    created_at: string;
};

const sourceLabels: Record<string, string> = {
    manual: 'Manual',
    transfer: 'Transferência',
    import: 'Importação',
    rental: 'Aluguer',
};

export default function VehicleShow({
    vehicle,
    statusHistory,
    odometerHistory,
    transfers,
    nextStatuses,
    transferBranches,
}: {
    vehicle: Vehicle;
    statusHistory: StatusEntry[];
    odometerHistory: OdometerEntry[];
    transfers: Transfer[];
    nextStatuses: VehicleStatus[];
    transferBranches: Option[];
}) {
    const title = `${vehicle.plate}, ${vehicle.model?.make ?? ''} ${vehicle.model?.name ?? ''}`;
    const isAvailable = vehicle.status?.code === 'available';

    return (
        <>
            <Head title={vehicle.plate} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={`${vehicle.category?.name ?? ''}, delegação ${vehicle.branch?.name ?? ''}`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {vehicle.can.change_status &&
                                nextStatuses.length > 0 && (
                                    <StatusDialog
                                        vehicle={vehicle}
                                        statuses={nextStatuses}
                                    />
                                )}
                            {vehicle.can.update && (
                                <OdometerDialog vehicle={vehicle} />
                            )}
                            {vehicle.can.transfer && isAvailable && (
                                <TransferDialog
                                    vehicle={vehicle}
                                    branches={transferBranches}
                                />
                            )}
                            {vehicle.can.update && (
                                <Button variant="outline" asChild>
                                    <Link
                                        href={vehiclesRoutes.edit(vehicle.id)}
                                    >
                                        <Pencil /> Editar
                                    </Link>
                                </Button>
                            )}
                        </div>
                    }
                />

                <div className="grid gap-6 lg:grid-cols-3">
                    <section className="rounded-xl border bg-card p-4 md:p-6 lg:col-span-1">
                        <div className="mb-4 flex items-center justify-between">
                            <h2 className="font-medium">Dados</h2>
                            {vehicle.status && (
                                <StatusBadge tone={vehicle.status.colour}>
                                    {vehicle.status.name}
                                </StatusBadge>
                            )}
                        </div>
                        <dl className="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                            <Item label="Matrícula">
                                <span className="font-mono">
                                    {vehicle.plate} ({vehicle.plate_country})
                                </span>
                            </Item>
                            <Item label="VIN">
                                <span className="font-mono text-xs break-all">
                                    {vehicle.vin}
                                </span>
                            </Item>
                            <Item label="Ano">{vehicle.year}</Item>
                            <Item label="Cor">{vehicle.colour}</Item>
                            <Item label="Combustível">
                                {vehicle.fuel_type_label}
                            </Item>
                            <Item label="Caixa">
                                {vehicle.transmission_label}
                            </Item>
                            <Item label="Lugares">{vehicle.seats}</Item>
                            <Item label="Quilometragem">
                                {formatKm(vehicle.odometer_km)}
                            </Item>
                            <Item label="Propriedade">
                                {vehicle.ownership_label}
                                {vehicle.lessor && ` (${vehicle.lessor})`}
                            </Item>
                            {vehicle.retired_on && (
                                <Item label="Abatida em">
                                    {formatDate(vehicle.retired_on)}
                                </Item>
                            )}
                            {vehicle.notes && (
                                <div className="col-span-2">
                                    <dt className="text-muted-foreground">
                                        Observações
                                    </dt>
                                    <dd>{vehicle.notes}</dd>
                                </div>
                            )}
                        </dl>
                    </section>

                    <section className="rounded-xl border bg-card p-4 md:p-6 lg:col-span-2">
                        <h2 className="mb-4 font-medium">
                            Histórico de estados
                        </h2>
                        <ol className="space-y-3">
                            {statusHistory.map((entry) => (
                                <li
                                    key={entry.id}
                                    className="flex flex-wrap items-start justify-between gap-2 border-b pb-3 text-sm last:border-0 last:pb-0"
                                >
                                    <div className="grid gap-1">
                                        <div className="flex items-center gap-2">
                                            {entry.from && (
                                                <span className="text-muted-foreground">
                                                    {entry.from} →
                                                </span>
                                            )}
                                            <StatusBadge tone={entry.to_colour}>
                                                {entry.to}
                                            </StatusBadge>
                                        </div>
                                        {entry.reason && (
                                            <p className="text-muted-foreground">
                                                {entry.reason}
                                            </p>
                                        )}
                                    </div>
                                    <div className="text-right text-xs text-muted-foreground">
                                        <div>
                                            {formatDateTime(entry.created_at)}
                                        </div>
                                        <div>{entry.author ?? 'Sistema'}</div>
                                    </div>
                                </li>
                            ))}
                        </ol>
                    </section>

                    <section className="rounded-xl border bg-card p-4 md:p-6 lg:col-span-1">
                        <h2 className="mb-4 font-medium">Quilometragem</h2>
                        <ol className="space-y-2 text-sm">
                            {odometerHistory.map((entry) => (
                                <li
                                    key={entry.id}
                                    className="flex justify-between gap-2"
                                >
                                    <span className="tabular-nums">
                                        {formatKm(entry.km)}
                                        <span className="ml-2 text-xs text-muted-foreground">
                                            {sourceLabels[entry.source] ??
                                                entry.source}
                                        </span>
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {formatDateTime(entry.created_at)}
                                    </span>
                                </li>
                            ))}
                        </ol>
                    </section>

                    <section className="rounded-xl border bg-card p-4 md:p-6 lg:col-span-2">
                        <h2 className="mb-4 font-medium">Transferências</h2>
                        {transfers.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Sem transferências.
                            </p>
                        ) : (
                            <ol className="space-y-2 text-sm">
                                {transfers.map((t) => (
                                    <li
                                        key={t.id}
                                        className="flex flex-wrap items-center justify-between gap-2"
                                    >
                                        <span>
                                            {t.from_branch?.name} →{' '}
                                            {t.to_branch?.name}
                                        </span>
                                        <span className="flex items-center gap-2">
                                            <StatusBadge
                                                tone={transferTone[t.status]}
                                            >
                                                {t.status_label}
                                            </StatusBadge>
                                            <span className="text-xs text-muted-foreground">
                                                {formatDateTime(t.requested_at)}
                                            </span>
                                        </span>
                                    </li>
                                ))}
                            </ol>
                        )}
                    </section>
                </div>
            </div>
        </>
    );
}

function Item({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium">{children}</dd>
        </div>
    );
}

function StatusDialog({
    vehicle,
    statuses,
}: {
    vehicle: Vehicle;
    statuses: VehicleStatus[];
}) {
    const [open, setOpen] = useState(false);
    const [statusId, setStatusId] = useState('');
    const selected = statuses.find((s) => String(s.id) === statusId);
    const needsReason =
        selected !== undefined &&
        (selected.requires_reason || selected.code === 'retired');

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">
                    <RefreshCw /> Mudar estado
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Mudar estado de {vehicle.plate}</DialogTitle>
                    <DialogDescription>
                        Estado actual: {vehicle.status?.name}. A mudança fica
                        registada no histórico.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...VehicleController.updateStatus.form(vehicle.id)}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <Field
                                label="Novo estado"
                                name="status_id"
                                error={errors.status_id}
                            >
                                <Select
                                    name="status_id"
                                    value={statusId}
                                    onValueChange={setStatusId}
                                    required
                                >
                                    <SelectTrigger
                                        id="status_id"
                                        className="w-full"
                                    >
                                        <SelectValue placeholder="Seleccione" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {statuses.map((s) => (
                                            <SelectItem
                                                key={s.id}
                                                value={String(s.id)}
                                            >
                                                {s.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </Field>
                            <Field
                                label="Motivo"
                                name="reason"
                                error={errors.reason}
                                optional={!needsReason}
                            >
                                <Input
                                    id="reason"
                                    name="reason"
                                    maxLength={500}
                                    required={needsReason}
                                />
                            </Field>
                            {selected?.code === 'retired' && (
                                <p className="text-sm text-destructive">
                                    «Abatida» é definitivo: a viatura sai da
                                    frota activa.
                                </p>
                            )}
                            <DialogFooter>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    variant={
                                        selected?.code === 'retired'
                                            ? 'destructive'
                                            : 'default'
                                    }
                                >
                                    {processing && <Spinner />}
                                    Confirmar
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function OdometerDialog({ vehicle }: { vehicle: Vehicle }) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">
                    <Gauge /> Registar km
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Registar quilometragem</DialogTitle>
                    <DialogDescription>
                        Actual: {formatKm(vehicle.odometer_km)}. O valor não
                        pode ser inferior.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...VehicleController.recordOdometer.form(vehicle.id)}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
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
                                    min={vehicle.odometer_km}
                                    defaultValue={vehicle.odometer_km}
                                    required
                                />
                            </Field>
                            <DialogFooter>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Registar
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function TransferDialog({
    vehicle,
    branches,
}: {
    vehicle: Vehicle;
    branches: Option[];
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">
                    <ArrowLeftRight /> Transferir
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Pedir transferência</DialogTitle>
                    <DialogDescription>
                        De {vehicle.branch?.name}. A delegação de origem expede
                        e a de destino recebe.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...TransferController.store.form()}
                    transform={(data) => ({ ...data, vehicle_id: vehicle.id })}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <Field
                                label="Delegação de destino"
                                name="to_branch_id"
                                error={errors.to_branch_id ?? errors.vehicle_id}
                            >
                                <Select name="to_branch_id" required>
                                    <SelectTrigger
                                        id="to_branch_id"
                                        className="w-full"
                                    >
                                        <SelectValue placeholder="Seleccione" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {branches.map((b) => (
                                            <SelectItem
                                                key={b.value}
                                                value={b.value}
                                            >
                                                {b.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </Field>
                            <Field
                                label="Data prevista"
                                name="expected_on"
                                error={errors.expected_on}
                                optional
                            >
                                <Input
                                    id="expected_on"
                                    name="expected_on"
                                    type="date"
                                />
                            </Field>
                            <Field
                                label="Observações"
                                name="notes"
                                error={errors.notes}
                                optional
                            >
                                <Input
                                    id="notes"
                                    name="notes"
                                    maxLength={1000}
                                />
                            </Field>
                            <DialogFooter>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Pedir transferência
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

VehicleShow.layout = {
    breadcrumbs: [{ title: 'Viaturas', href: vehiclesRoutes.index() }],
};

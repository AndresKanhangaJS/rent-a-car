import { Form, Head } from '@inertiajs/react';
import { Lock, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import StatusController from '@/actions/App/Modules/Fleet/Http/Controllers/StatusController';
import { ActiveCheckbox } from '@/components/active-checkbox';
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
import statusesRoutes from '@/routes/fleet/statuses';
import type { VehicleStatus } from '../types';

const colours = [
    { value: 'warning', label: 'Amarelo (atenção)' },
    { value: 'danger', label: 'Vermelho (grave)' },
    { value: 'info', label: 'Azul (informativo)' },
    { value: 'neutral', label: 'Cinzento (neutro)' },
];

export default function StatusesIndex({
    statuses,
}: {
    statuses: VehicleStatus[];
}) {
    const [editing, setEditing] = useState<VehicleStatus | 'new' | null>(null);

    return (
        <>
            <Head title="Estados de viatura" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Estados de viatura"
                    description="Os estados de sistema são fixos. Os estados de indisponibilidade podem ser criados e editados."
                    actions={
                        <Button onClick={() => setEditing('new')}>
                            <Plus /> Novo estado
                        </Button>
                    }
                />

                <div className="rounded-xl border bg-card">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Estado</TableHead>
                                <TableHead>Tipo</TableHead>
                                <TableHead className="hidden sm:table-cell">
                                    Motivo obrigatório
                                </TableHead>
                                <TableHead className="hidden sm:table-cell">
                                    Viaturas
                                </TableHead>
                                <TableHead className="w-12">
                                    <span className="sr-only">Acções</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {statuses.map((s) => (
                                <TableRow key={s.id}>
                                    <TableCell>
                                        <StatusBadge tone={s.colour}>
                                            {s.name}
                                        </StatusBadge>
                                        {!s.is_active && (
                                            <span className="ml-2 text-xs text-muted-foreground">
                                                (inactivo)
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-sm">
                                        {s.kind === 'system'
                                            ? 'Sistema'
                                            : 'Indisponibilidade'}
                                    </TableCell>
                                    <TableCell className="hidden text-sm sm:table-cell">
                                        {s.requires_reason ? 'Sim' : 'Não'}
                                    </TableCell>
                                    <TableCell className="hidden tabular-nums sm:table-cell">
                                        {s.vehicles_count ?? 0}
                                    </TableCell>
                                    <TableCell>
                                        {s.kind === 'system' ? (
                                            <Lock
                                                className="size-4 text-muted-foreground"
                                                aria-label="Estado de sistema"
                                            />
                                        ) : (
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Editar ${s.name}`}
                                                onClick={() => setEditing(s)}
                                            >
                                                <Pencil />
                                            </Button>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            </div>

            {editing !== null && (
                <StatusDialog
                    status={editing === 'new' ? null : editing}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function StatusDialog({
    status,
    onClose,
}: {
    status: VehicleStatus | null;
    onClose: () => void;
}) {
    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {status ? `Editar ${status.name}` : 'Novo estado'}
                    </DialogTitle>
                    <DialogDescription>
                        Uma viatura neste estado fica indisponível para aluguer.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...(status
                        ? StatusController.update.form(status.id)
                        : StatusController.store.form())}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label="Nome"
                                    name="name"
                                    error={errors.name}
                                >
                                    <Input
                                        id="name"
                                        name="name"
                                        required
                                        maxLength={80}
                                        defaultValue={status?.name}
                                    />
                                </Field>
                                <Field
                                    label="Cor"
                                    name="colour"
                                    error={errors.colour}
                                >
                                    <Select
                                        name="colour"
                                        defaultValue={
                                            status?.colour ?? 'warning'
                                        }
                                    >
                                        <SelectTrigger
                                            id="colour"
                                            className="w-full"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {colours.map((c) => (
                                                <SelectItem
                                                    key={c.value}
                                                    value={c.value}
                                                >
                                                    {c.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </Field>
                            </div>
                            <ActiveCheckbox
                                name="requires_reason"
                                label="Motivo obrigatório"
                                defaultChecked={
                                    status?.requires_reason ?? false
                                }
                                hint="Exige um motivo ao colocar a viatura neste estado."
                            />
                            <ActiveCheckbox
                                defaultChecked={status?.is_active ?? true}
                                hint="Só é possível desactivar se não houver viaturas neste estado."
                            />
                            {errors.is_active && (
                                <p className="text-sm text-destructive">
                                    {errors.is_active}
                                </p>
                            )}
                            <DialogFooter>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Guardar
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

StatusesIndex.layout = {
    breadcrumbs: [{ title: 'Estados', href: statusesRoutes.index() }],
};

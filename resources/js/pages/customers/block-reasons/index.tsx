import { Form, Head } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import BlockReasonController from '@/actions/App/Modules/Customers/Http/Controllers/BlockReasonController';
import { ActiveCheckbox } from '@/components/active-checkbox';
import { EmptyState } from '@/components/data-table/empty-state';
import { Field } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import customersRoutes from '@/routes/customers';

type Reason = { id: number; name: string; is_active: boolean; uses: number };

export default function BlockReasonsIndex({ reasons }: { reasons: Reason[] }) {
    const [editing, setEditing] = useState<Reason | 'new' | null>(null);

    return (
        <>
            <Head title="Motivos de bloqueio" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Motivos de bloqueio"
                    description="Lista usada ao bloquear e desbloquear clientes. Motivos já usados desactivam-se, não se eliminam."
                    actions={
                        <Button onClick={() => setEditing('new')}>
                            <Plus /> Novo motivo
                        </Button>
                    }
                />

                <div className="rounded-xl border bg-card">
                    {reasons.length === 0 ? (
                        <EmptyState
                            title="Sem motivos"
                            description="Crie os motivos (ex.: pagamentos em atraso, danos não pagos, situação regularizada)."
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Motivo</TableHead>
                                    <TableHead className="hidden sm:table-cell">
                                        Utilizações
                                    </TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead className="w-12">
                                        <span className="sr-only">Acções</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {reasons.map((r) => (
                                    <TableRow key={r.id}>
                                        <TableCell className="font-medium">
                                            {r.name}
                                        </TableCell>
                                        <TableCell className="hidden tabular-nums sm:table-cell">
                                            {r.uses}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                tone={
                                                    r.is_active
                                                        ? 'success'
                                                        : 'neutral'
                                                }
                                            >
                                                {r.is_active
                                                    ? 'Activo'
                                                    : 'Inactivo'}
                                            </StatusBadge>
                                        </TableCell>
                                        <TableCell>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Editar ${r.name}`}
                                                onClick={() => setEditing(r)}
                                            >
                                                <Pencil />
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </div>
            </div>

            {editing !== null && (
                <ReasonDialog
                    reason={editing === 'new' ? null : editing}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function ReasonDialog({
    reason,
    onClose,
}: {
    reason: Reason | null;
    onClose: () => void;
}) {
    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {reason ? `Editar ${reason.name}` : 'Novo motivo'}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...(reason
                        ? BlockReasonController.update.form(reason.id)
                        : BlockReasonController.store.form())}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <Field
                                label="Motivo"
                                name="name"
                                error={errors.name}
                            >
                                <Input
                                    id="name"
                                    name="name"
                                    required
                                    maxLength={120}
                                    defaultValue={reason?.name}
                                />
                            </Field>
                            <ActiveCheckbox
                                defaultChecked={reason?.is_active ?? true}
                                hint="Motivos inactivos deixam de aparecer ao bloquear."
                            />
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

BlockReasonsIndex.layout = {
    breadcrumbs: [
        { title: 'Clientes', href: customersRoutes.index() },
        {
            title: 'Motivos de bloqueio',
            href: customersRoutes.blockReasons.index(),
        },
    ],
};

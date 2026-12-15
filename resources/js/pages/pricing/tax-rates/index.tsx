import { Form, Head } from '@inertiajs/react';
import { Pencil, Percent, Plus } from 'lucide-react';
import { useState } from 'react';
import TaxRateController from '@/actions/App/Modules/Pricing/Http/Controllers/TaxRateController';
import { ActiveCheckbox } from '@/components/active-checkbox';
import { EmptyState } from '@/components/data-table/empty-state';
import { PageHeader } from '@/components/page-header';
import { TextField } from '@/components/pricing/fields';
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
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDate, formatPercent } from '@/lib/format';
import taxRatesRoutes from '@/routes/pricing/tax-rates';

type TaxRate = {
    id: number;
    code: string;
    name: string;
    rate_bp: number;
    valid_from: string;
    valid_to: string | null;
    is_active: boolean;
};

export default function TaxRatesIndex({
    rates,
    can,
}: {
    rates: TaxRate[];
    can: { manage: boolean };
}) {
    const [editing, setEditing] = useState<TaxRate | 'new' | null>(null);

    return (
        <>
            <Head title="Impostos" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Taxas de imposto"
                    description="Aplica-se a taxa em vigor na data de levantamento. Para mudar a taxa, crie uma nova com a data de início."
                    actions={
                        can.manage && (
                            <Button onClick={() => setEditing('new')}>
                                <Plus /> Nova taxa
                            </Button>
                        )
                    }
                />

                <div className="rounded-xl border bg-card">
                    {rates.length === 0 ? (
                        <EmptyState
                            icon={Percent}
                            title="Sem taxas"
                            description="Sem taxa em vigor, não é possível fazer cotações."
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Código</TableHead>
                                    <TableHead>Taxa</TableHead>
                                    <TableHead className="hidden sm:table-cell">
                                        Vigência
                                    </TableHead>
                                    <TableHead>Estado</TableHead>
                                    {can.manage && (
                                        <TableHead className="w-12">
                                            <span className="sr-only">
                                                Acções
                                            </span>
                                        </TableHead>
                                    )}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rates.map((t) => (
                                    <TableRow key={t.id}>
                                        <TableCell>
                                            <div className="font-mono text-xs font-medium">
                                                {t.code}
                                            </div>
                                            <div className="text-sm">
                                                {t.name}
                                            </div>
                                        </TableCell>
                                        <TableCell className="tabular-nums">
                                            {formatPercent(t.rate_bp)}
                                        </TableCell>
                                        <TableCell className="hidden text-sm sm:table-cell">
                                            {formatDate(t.valid_from)} →{' '}
                                            {t.valid_to
                                                ? formatDate(t.valid_to)
                                                : 'sem fim'}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                tone={
                                                    t.is_active
                                                        ? 'success'
                                                        : 'neutral'
                                                }
                                            >
                                                {t.is_active
                                                    ? 'Activa'
                                                    : 'Inactiva'}
                                            </StatusBadge>
                                        </TableCell>
                                        {can.manage && (
                                            <TableCell>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Editar ${t.code}`}
                                                    onClick={() =>
                                                        setEditing(t)
                                                    }
                                                >
                                                    <Pencil />
                                                </Button>
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </div>
            </div>

            {editing !== null && (
                <Dialog open onOpenChange={(open) => !open && setEditing(null)}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                {editing === 'new'
                                    ? 'Nova taxa'
                                    : `Editar ${editing.code}`}
                            </DialogTitle>
                            <DialogDescription>
                                {editing === 'new'
                                    ? 'O código liga a taxa aos tarifários (ex.: IVA). Código, taxa e início não se alteram depois.'
                                    : `${formatPercent(editing.rate_bp)} em vigor desde ${formatDate(editing.valid_from)}. Para mudar a taxa, crie uma nova com outra data de início.`}
                            </DialogDescription>
                        </DialogHeader>
                        <Form
                            {...(editing === 'new'
                                ? TaxRateController.store.form()
                                : TaxRateController.update.form(editing.id))}
                            options={{ preserveScroll: true }}
                            onSuccess={() => setEditing(null)}
                            className="grid gap-4"
                        >
                            {({ processing, errors }) => {
                                const t = editing === 'new' ? null : editing;

                                return (
                                    <>
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            {!t && (
                                                <>
                                                    <TextField
                                                        label="Código"
                                                        name="code"
                                                        error={errors.code}
                                                        required
                                                        maxLength={20}
                                                        mono
                                                    />
                                                    <TextField
                                                        label="Taxa (%)"
                                                        name="rate"
                                                        inputMode="decimal"
                                                        error={errors.rate_bp}
                                                        required
                                                    />
                                                </>
                                            )}
                                            <TextField
                                                label="Nome"
                                                name="name"
                                                error={errors.name}
                                                defaultValue={t?.name}
                                                required
                                                maxLength={120}
                                                className="sm:col-span-2"
                                            />
                                            {!t && (
                                                <TextField
                                                    label="Em vigor desde"
                                                    name="valid_from"
                                                    type="date"
                                                    error={errors.valid_from}
                                                    required
                                                />
                                            )}
                                            <TextField
                                                label="Até"
                                                name="valid_to"
                                                type="date"
                                                error={errors.valid_to}
                                                defaultValue={t?.valid_to}
                                                optional
                                            />
                                        </div>
                                        <ActiveCheckbox
                                            label="Activa"
                                            defaultChecked={
                                                t?.is_active ?? true
                                            }
                                        />
                                        <DialogFooter>
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                            >
                                                {processing && <Spinner />}
                                                Guardar
                                            </Button>
                                        </DialogFooter>
                                    </>
                                );
                            }}
                        </Form>
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}

TaxRatesIndex.layout = {
    breadcrumbs: [{ title: 'Impostos', href: taxRatesRoutes.index() }],
};

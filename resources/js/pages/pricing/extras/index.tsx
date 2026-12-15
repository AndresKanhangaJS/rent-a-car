import { Form, Head } from '@inertiajs/react';
import { PackagePlus, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import ExtraController from '@/actions/App/Modules/Pricing/Http/Controllers/ExtraController';
import { ActiveCheckbox } from '@/components/active-checkbox';
import { EmptyState } from '@/components/data-table/empty-state';
import { PageHeader } from '@/components/page-header';
import {
    BranchPicker,
    SelectField,
    TextField,
} from '@/components/pricing/fields';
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
import { formatMoney, moneyInput } from '@/lib/format';
import extrasRoutes from '@/routes/pricing/extras';
import type { Option } from '@/types';

type Extra = {
    id: number;
    code: string;
    name: string;
    charge_unit: string;
    charge_unit_label: string;
    currency: string;
    decimals: number;
    amount: number;
    max_amount: number | null;
    max_quantity: number;
    tax_code: string | null;
    is_active: boolean;
};

type Options = { currencies: Option[]; taxCodes: Option[]; units: Option[] };

const NO_TAX = '__plan__';

export default function ExtrasIndex({
    extras,
    filters,
    branches,
    options,
    can,
}: {
    extras: Extra[];
    filters: { branch: string };
    branches: Option[];
    options: Options;
    can: { manage: boolean };
}) {
    const [editing, setEditing] = useState<Extra | 'new' | null>(null);

    return (
        <>
            <Head title="Extras" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Extras"
                    description="Serviços e equipamentos cobrados por aluguer, por dia ou por hora, com valor máximo opcional."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <BranchPicker
                                url={extrasRoutes.index().url}
                                value={filters.branch}
                                branches={branches}
                            />
                            {can.manage && (
                                <Button onClick={() => setEditing('new')}>
                                    <Plus /> Novo extra
                                </Button>
                            )}
                        </div>
                    }
                />

                <div className="rounded-xl border bg-card">
                    {extras.length === 0 ? (
                        <EmptyState
                            icon={PackagePlus}
                            title="Sem extras"
                            description="Ex.: motorista, condutor adicional, cadeira de criança, GPS, redução de franquia, entrega e recolha, taxa de aeroporto."
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Extra</TableHead>
                                    <TableHead>Valor</TableHead>
                                    <TableHead className="hidden md:table-cell">
                                        Máximo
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
                                {extras.map((e) => (
                                    <TableRow key={e.id}>
                                        <TableCell>
                                            <div className="font-medium">
                                                {e.name}
                                            </div>
                                            <div className="font-mono text-xs text-muted-foreground">
                                                {e.code}
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-sm tabular-nums">
                                            {formatMoney(
                                                e.amount,
                                                e.currency,
                                                e.decimals,
                                            )}{' '}
                                            <span className="text-muted-foreground">
                                                {e.charge_unit_label.toLowerCase()}
                                            </span>
                                        </TableCell>
                                        <TableCell className="hidden text-sm tabular-nums md:table-cell">
                                            {e.max_amount === null
                                                ? '-'
                                                : formatMoney(
                                                      e.max_amount,
                                                      e.currency,
                                                      e.decimals,
                                                  )}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                tone={
                                                    e.is_active
                                                        ? 'success'
                                                        : 'neutral'
                                                }
                                            >
                                                {e.is_active
                                                    ? 'Activo'
                                                    : 'Inactivo'}
                                            </StatusBadge>
                                        </TableCell>
                                        {can.manage && (
                                            <TableCell>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Editar ${e.name}`}
                                                    onClick={() =>
                                                        setEditing(e)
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
                <ExtraDialog
                    extra={editing === 'new' ? null : editing}
                    branchId={filters.branch}
                    options={options}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function ExtraDialog({
    extra,
    branchId,
    options,
    onClose,
}: {
    extra: Extra | null;
    branchId: string;
    options: Options;
    onClose: () => void;
}) {
    const [tax, setTax] = useState(extra?.tax_code ?? NO_TAX);

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {extra ? `Editar ${extra.name}` : 'Novo extra'}
                    </DialogTitle>
                    <DialogDescription>
                        O extra só pode ser usado em tarifários da mesma moeda.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...(extra
                        ? ExtraController.update.form(extra.id)
                        : ExtraController.store.form())}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            {!extra && (
                                <input
                                    type="hidden"
                                    name="branch_id"
                                    value={branchId}
                                />
                            )}
                            <input
                                type="hidden"
                                name="tax_code"
                                value={tax === NO_TAX ? '' : tax}
                            />
                            <div className="grid gap-4 sm:grid-cols-2">
                                {!extra && (
                                    <TextField
                                        label="Código"
                                        name="code"
                                        error={errors.code}
                                        required
                                        maxLength={20}
                                        mono
                                    />
                                )}
                                <TextField
                                    label="Nome"
                                    name="name"
                                    error={errors.name}
                                    defaultValue={extra?.name}
                                    required
                                    maxLength={120}
                                    className={extra ? 'sm:col-span-2' : ''}
                                />
                                <SelectField
                                    label="Cobrança"
                                    name="charge_unit"
                                    error={errors.charge_unit}
                                    options={options.units}
                                    defaultValue={extra?.charge_unit ?? 'day'}
                                />
                                <SelectField
                                    label="Moeda"
                                    name="currency"
                                    error={errors.currency}
                                    options={options.currencies}
                                    defaultValue={extra?.currency ?? 'AOA'}
                                />
                                <TextField
                                    label="Valor"
                                    name="amount"
                                    inputMode="decimal"
                                    error={errors.amount}
                                    defaultValue={moneyInput(
                                        extra?.amount,
                                        extra?.decimals,
                                    )}
                                    required
                                />
                                <TextField
                                    label="Valor máximo"
                                    name="max_amount"
                                    inputMode="decimal"
                                    error={errors.max_amount}
                                    defaultValue={moneyInput(
                                        extra?.max_amount,
                                        extra?.decimals,
                                    )}
                                    optional
                                    hint="Total máximo por aluguer, por unidade pedida."
                                />
                                <TextField
                                    label="Quantidade máxima"
                                    name="max_quantity"
                                    type="number"
                                    error={errors.max_quantity}
                                    defaultValue={extra?.max_quantity ?? 1}
                                />
                                <SelectField
                                    label="Imposto"
                                    name="tax_code_select"
                                    error={errors.tax_code}
                                    options={[
                                        {
                                            value: NO_TAX,
                                            label: 'O do tarifário',
                                        },
                                        ...options.taxCodes,
                                    ]}
                                    value={tax}
                                    onValueChange={setTax}
                                />
                            </div>
                            <ActiveCheckbox
                                defaultChecked={extra?.is_active ?? true}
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

ExtrasIndex.layout = {
    breadcrumbs: [{ title: 'Extras', href: extrasRoutes.index() }],
};

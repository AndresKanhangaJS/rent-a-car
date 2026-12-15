import { Form, Head, router } from '@inertiajs/react';
import { Copy, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import RatePlanController from '@/actions/App/Modules/Pricing/Http/Controllers/RatePlanController';
import RatePlanItemController from '@/actions/App/Modules/Pricing/Http/Controllers/RatePlanItemController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/data-table/empty-state';
import { Field } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { SelectField, TextField } from '@/components/pricing/fields';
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
import { formatDate, formatMoney, moneyInput } from '@/lib/format';
import ratePlansRoutes from '@/routes/pricing/rate-plans';
import type { Option } from '@/types';
import { hoursLabel } from '../types';
import type { Band, PriceItem, RatePlan } from '../types';
import { RatePlanDialog } from './index';

type Options = {
    currencies: Option[];
    taxCodes: Option[];
    targets: Record<'category' | 'model' | 'vehicle', Option[]>;
    targetTypes: Option[];
    units: Option[];
    seasons: Option[];
    branches: Option[];
};

const BASE = '__base__';

export default function RatePlanShow({
    plan,
    items,
    options,
    can,
}: {
    plan: RatePlan & { decimals: number };
    items: PriceItem[];
    options: Options | null;
    can: { manage: boolean };
}) {
    const [editingPlan, setEditingPlan] = useState(false);
    const [copying, setCopying] = useState(false);
    const [item, setItem] = useState<PriceItem | 'new' | null>(null);
    const [deleting, setDeleting] = useState<PriceItem | null>(null);
    const [processing, setProcessing] = useState(false);
    const money = (v: number) => formatMoney(v, plan.currency, plan.decimals);

    return (
        <>
            <Head title={plan.name} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={plan.name}
                    description={`${plan.code}, em vigor desde ${formatDate(plan.valid_from)}${plan.valid_to ? ` até ${formatDate(plan.valid_to)}` : ', sem data de fim'}. Valores em ${plan.currency}, com ${plan.tax_code} ${plan.prices_include_tax ? 'incluído' : 'acrescido'}.`}
                    actions={
                        can.manage &&
                        options && (
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    variant="outline"
                                    onClick={() => setCopying(true)}
                                >
                                    <Copy /> Copiar
                                </Button>
                                <Button
                                    variant="outline"
                                    onClick={() => setEditingPlan(true)}
                                >
                                    <Pencil /> Editar
                                </Button>
                                <Button onClick={() => setItem('new')}>
                                    <Plus /> Preço
                                </Button>
                            </div>
                        )
                    }
                />

                <div className="flex flex-wrap items-center gap-3 text-sm">
                    <StatusBadge tone={plan.is_active ? 'success' : 'neutral'}>
                        {plan.is_active ? 'Activo' : 'Inactivo'}
                    </StatusBadge>
                    {(plan.min_hours !== null || plan.max_hours !== null) && (
                        <span className="text-muted-foreground">
                            Duração: {hoursLabel(plan.min_hours ?? 0)} a{' '}
                            {hoursLabel(plan.max_hours)}
                        </span>
                    )}
                    {plan.notes && (
                        <span className="text-muted-foreground">
                            {plan.notes}
                        </span>
                    )}
                </div>

                {items.length === 0 ? (
                    <div className="rounded-xl border bg-card">
                        <EmptyState
                            title="Sem preços"
                            description="Adicione preços por categoria, modelo ou viatura, com escalões de duração."
                        />
                    </div>
                ) : (
                    <div className="grid gap-4 lg:grid-cols-2">
                        {items.map((i) => (
                            <section
                                key={i.id}
                                className="rounded-xl border bg-card p-4"
                            >
                                <div className="mb-3 flex items-start justify-between gap-2">
                                    <div>
                                        <div className="font-medium">
                                            {i.target_label}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {i.target_type_label}
                                            {i.season
                                                ? `, época ${i.season}`
                                                : ', preço base'}
                                        </div>
                                    </div>
                                    {can.manage && (
                                        <div className="flex gap-1">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Editar ${i.target_label}`}
                                                onClick={() => setItem(i)}
                                            >
                                                <Pencil />
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Remover ${i.target_label}`}
                                                onClick={() => setDeleting(i)}
                                            >
                                                <Trash2 />
                                            </Button>
                                        </div>
                                    )}
                                </div>
                                <table className="w-full text-sm">
                                    <tbody className="divide-y">
                                        {i.bands.map((b) => (
                                            <tr key={b.from_hours}>
                                                <td className="py-1.5 text-muted-foreground">
                                                    {hoursLabel(b.from_hours)} –{' '}
                                                    {hoursLabel(b.to_hours)}
                                                </td>
                                                <td className="py-1.5 text-right tabular-nums">
                                                    {money(b.amount)} /{' '}
                                                    {b.unit_label?.toLowerCase()}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                                <div className="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                                    <span>
                                        Km:{' '}
                                        {i.km_included_per_day === null
                                            ? 'ilimitada'
                                            : `${i.km_included_per_day} por dia, depois ${money(i.extra_km_amount)} por km`}
                                    </span>
                                    <span>
                                        Caução: {money(i.deposit_amount)}
                                    </span>
                                </div>
                            </section>
                        ))}
                    </div>
                )}
            </div>

            {editingPlan && options && (
                <RatePlanDialog
                    plan={plan}
                    options={options}
                    onClose={() => setEditingPlan(false)}
                />
            )}

            {copying && options && (
                <Dialog
                    open
                    onOpenChange={(open) => !open && setCopying(false)}
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Copiar {plan.name}</DialogTitle>
                            <DialogDescription>
                                A cópia fica inactiva. Para outra delegação,
                                preços de viaturas não são copiados e os de
                                época só se lá existir uma época com o mesmo
                                nome.
                            </DialogDescription>
                        </DialogHeader>
                        <Form
                            {...RatePlanController.copy.form(plan.id)}
                            className="grid gap-4"
                        >
                            {({ processing: busy, errors }) => (
                                <>
                                    <SelectField
                                        label="Delegação de destino"
                                        name="branch_id"
                                        error={errors.branch_id}
                                        options={options.branches}
                                        defaultValue={String(plan.branch_id)}
                                    />
                                    <TextField
                                        label="Código"
                                        name="code"
                                        error={errors.code}
                                        required
                                        maxLength={20}
                                        mono
                                    />
                                    <TextField
                                        label="Nome"
                                        name="name"
                                        error={errors.name}
                                        defaultValue={plan.name}
                                        required
                                        maxLength={120}
                                    />
                                    <DialogFooter>
                                        <Button type="submit" disabled={busy}>
                                            {busy && <Spinner />}
                                            Copiar
                                        </Button>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            )}

            {item !== null && options && (
                <ItemDialog
                    plan={plan}
                    item={item === 'new' ? null : item}
                    options={options}
                    onClose={() => setItem(null)}
                />
            )}

            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
                title="Remover preço?"
                description={`O preço de ${deleting?.target_label ?? ''}${deleting?.season ? ` (${deleting.season})` : ''} deixa de se aplicar. Cotações já feitas não mudam.`}
                confirmLabel="Remover"
                destructive
                processing={processing}
                onConfirm={() =>
                    deleting &&
                    router.delete(
                        RatePlanItemController.destroy({
                            ratePlan: plan.id,
                            item: deleting.id,
                        }).url,
                        {
                            preserveScroll: true,
                            onStart: () => setProcessing(true),
                            onFinish: () => {
                                setProcessing(false);
                                setDeleting(null);
                            },
                        },
                    )
                }
            />
        </>
    );
}

type BandRow = { unit: Band['unit']; to: string; amount: string };

function ItemDialog({
    plan,
    item,
    options,
    onClose,
}: {
    plan: RatePlan & { decimals: number };
    item: PriceItem | null;
    options: Options;
    onClose: () => void;
}) {
    const [targetType, setTargetType] = useState<PriceItem['target_type']>(
        item?.target_type ?? 'category',
    );
    const [rows, setRows] = useState<BandRow[]>(
        item?.bands.map((b) => ({
            unit: b.unit,
            to: b.to_hours === null ? '' : String(b.to_hours),
            amount: moneyInput(b.amount, plan.decimals),
        })) ?? [
            { unit: 'hour', to: '24', amount: '' },
            { unit: 'day', to: '', amount: '' },
        ],
    );
    const fromOf = (i: number) => (i === 0 ? 0 : Number(rows[i - 1].to || 0));
    const setRow = (i: number, patch: Partial<BandRow>) =>
        setRows(rows.map((r, j) => (j === i ? { ...r, ...patch } : r)));

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        {item ? `Editar ${item.target_label}` : 'Novo preço'}
                    </DialogTitle>
                    <DialogDescription>
                        A duração total do aluguer escolhe o escalão. Valores em{' '}
                        {plan.currency}.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...(item
                        ? RatePlanItemController.update.form({
                              ratePlan: plan.id,
                              item: item.id,
                          })
                        : RatePlanItemController.store.form(plan.id))}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <SelectField
                                    label="Preço para"
                                    name="target_type"
                                    error={errors.target_type}
                                    options={options.targetTypes}
                                    value={targetType}
                                    onValueChange={(v) =>
                                        setTargetType(
                                            v as PriceItem['target_type'],
                                        )
                                    }
                                />
                                <SelectField
                                    key={targetType}
                                    label="Alvo"
                                    name="target_id"
                                    error={errors.target_id}
                                    options={options.targets[targetType]}
                                    defaultValue={
                                        item?.target_type === targetType
                                            ? String(item.target_id)
                                            : undefined
                                    }
                                />
                                <SeasonSelect
                                    seasons={options.seasons}
                                    defaultValue={item?.season_id ?? null}
                                    error={errors.season_id}
                                />
                                <TextField
                                    label="Km incluídos por dia"
                                    name="km_included_per_day"
                                    type="number"
                                    error={errors.km_included_per_day}
                                    defaultValue={item?.km_included_per_day}
                                    optional
                                    hint="Vazio = quilometragem ilimitada."
                                />
                                <TextField
                                    label="Preço por km extra"
                                    name="extra_km_amount"
                                    inputMode="decimal"
                                    error={errors.extra_km_amount}
                                    defaultValue={moneyInput(
                                        item?.extra_km_amount ?? 0,
                                        plan.decimals,
                                    )}
                                />
                                <TextField
                                    label="Caução"
                                    name="deposit_amount"
                                    inputMode="decimal"
                                    error={errors.deposit_amount}
                                    defaultValue={moneyInput(
                                        item?.deposit_amount ?? 0,
                                        plan.decimals,
                                    )}
                                />
                            </div>

                            <fieldset className="grid gap-2">
                                <legend className="mb-2 text-sm font-medium">
                                    Escalões de duração
                                </legend>
                                {rows.map((r, i) => (
                                    <div
                                        key={i}
                                        className="grid grid-cols-[1fr_1fr] items-end gap-2 sm:grid-cols-[7rem_5rem_6rem_1fr_auto]"
                                    >
                                        <input
                                            type="hidden"
                                            name={`bands[${i}][from_hours]`}
                                            value={fromOf(i)}
                                        />
                                        <input
                                            type="hidden"
                                            name={`bands[${i}][unit]`}
                                            value={r.unit}
                                        />
                                        <Select
                                            value={r.unit}
                                            onValueChange={(v) =>
                                                setRow(i, {
                                                    unit: v as Band['unit'],
                                                })
                                            }
                                        >
                                            <SelectTrigger
                                                aria-label="Unidade"
                                                className="w-full"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {options.units.map((u) => (
                                                    <SelectItem
                                                        key={u.value}
                                                        value={u.value}
                                                    >
                                                        {u.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <div className="text-sm text-muted-foreground sm:pb-2">
                                            desde {fromOf(i)} h
                                        </div>
                                        <Input
                                            aria-label="Até (horas)"
                                            name={`bands[${i}][to_hours]`}
                                            type="number"
                                            placeholder={
                                                i === rows.length - 1
                                                    ? 'sem fim'
                                                    : 'até (h)'
                                            }
                                            value={r.to}
                                            onChange={(e) =>
                                                setRow(i, {
                                                    to: e.target.value,
                                                })
                                            }
                                        />
                                        <Input
                                            aria-label="Valor"
                                            name={`bands[${i}][amount]`}
                                            inputMode="decimal"
                                            placeholder={`Valor (${plan.currency})`}
                                            value={r.amount}
                                            onChange={(e) =>
                                                setRow(i, {
                                                    amount: e.target.value,
                                                })
                                            }
                                            required
                                        />
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Remover escalão"
                                            disabled={rows.length === 1}
                                            onClick={() =>
                                                setRows(
                                                    rows.filter(
                                                        (_, j) => j !== i,
                                                    ),
                                                )
                                            }
                                        >
                                            <Trash2 />
                                        </Button>
                                        {(errors[`bands.${i}.amount`] ??
                                            errors[`bands.${i}.to_hours`]) && (
                                            <p className="col-span-full text-sm text-destructive">
                                                {errors[`bands.${i}.amount`] ??
                                                    errors[
                                                        `bands.${i}.to_hours`
                                                    ]}
                                            </p>
                                        )}
                                    </div>
                                ))}
                                {errors.bands && (
                                    <p className="text-sm text-destructive">
                                        {errors.bands}
                                    </p>
                                )}
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="justify-self-start"
                                    disabled={rows.length >= 20}
                                    onClick={() =>
                                        setRows([
                                            ...rows,
                                            { unit: 'day', to: '', amount: '' },
                                        ])
                                    }
                                >
                                    <Plus /> Escalão
                                </Button>
                                <p className="text-xs text-muted-foreground">
                                    Ex.: Hora 0–24 h; Dia 24–72 h (1–2 dias);
                                    Dia 72–168 h (3–6 dias); Semana a partir de
                                    168 h. Semana e mês cobram os dias que
                                    sobram ao valor diário equivalente.
                                </p>
                            </fieldset>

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

function SeasonSelect({
    seasons,
    defaultValue,
    error,
}: {
    seasons: Option[];
    defaultValue: number | null;
    error?: string;
}) {
    const [value, setValue] = useState(
        defaultValue === null ? BASE : String(defaultValue),
    );

    return (
        <Field
            label="Época"
            name="season_id"
            error={error}
            hint="Só épocas com preços próprios."
        >
            <input
                type="hidden"
                name="season_id"
                value={value === BASE ? '' : value}
            />
            <Select value={value} onValueChange={setValue}>
                <SelectTrigger id="season_id" className="w-full">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={BASE}>Preço base</SelectItem>
                    {seasons.map((s) => (
                        <SelectItem key={s.value} value={s.value}>
                            {s.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </Field>
    );
}

RatePlanShow.layout = {
    breadcrumbs: [{ title: 'Tarifários', href: ratePlansRoutes.index() }],
};

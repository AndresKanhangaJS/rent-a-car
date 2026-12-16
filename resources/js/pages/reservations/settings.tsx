import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Field } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { BranchPicker, SelectField } from '@/components/pricing/fields';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { moneyInput, percentInput } from '@/lib/format';
import reservationsRoutes from '@/routes/reservations';
import type { Option } from '@/types';

type Settings = {
    buffer_minutes: number;
    pending_hold_minutes: number;
    min_advance_minutes: number;
    max_advance_days: number;
    no_show_after_minutes: number;
    free_cancellation_hours: number;
    cancellation_fee_type: string;
    cancellation_fee_bp: number | null;
    cancellation_fee_amount: number | null;
    no_show_fee_type: string;
    no_show_fee_bp: number | null;
    no_show_fee_amount: number | null;
    fee_currency: string;
    requires_prepayment_default: boolean;
    one_way_extra_id: number | null;
};

type Limit = { role: string; label: string; max_bp: number };

const NONE = '__none__';

export default function ReservationSettings({
    filters,
    branches,
    settings,
    options,
    limits,
}: {
    filters: { branch: string };
    branches: Option[];
    settings: Settings | null;
    options: {
        feeTypes: Option[];
        currencies: Option[];
        extras: Option[];
        decimals: Record<string, number>;
    };
    limits: Limit[] | null;
}) {
    return (
        <>
            <Head title="Configuração de reservas" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Configuração de reservas"
                    description="Regras da delegação e limites de desconto manual por papel."
                    actions={
                        settings && (
                            <BranchPicker
                                url={reservationsRoutes.settings.edit().url}
                                value={filters.branch}
                                branches={branches}
                            />
                        )
                    }
                />

                {settings && (
                    <BranchSettings
                        key={filters.branch}
                        branchId={filters.branch}
                        settings={settings}
                        options={options}
                    />
                )}
                {limits && <DiscountLimits limits={limits} />}
            </div>
        </>
    );
}

function BranchSettings({
    branchId,
    settings: s,
    options,
}: {
    branchId: string;
    settings: Settings;
    options: {
        feeTypes: Option[];
        currencies: Option[];
        extras: Option[];
        decimals: Record<string, number>;
    };
}) {
    const decimals = options.decimals[s.fee_currency] ?? 2;
    const [form, setForm] = useState({
        buffer_minutes: String(s.buffer_minutes),
        pending_hold_minutes: String(s.pending_hold_minutes),
        min_advance_minutes: String(s.min_advance_minutes),
        max_advance_days: String(s.max_advance_days),
        no_show_after_minutes: String(s.no_show_after_minutes),
        free_cancellation_hours: String(s.free_cancellation_hours),
        cancellation_fee_type: s.cancellation_fee_type,
        cancellation_fee_percent: percentInput(s.cancellation_fee_bp),
        cancellation_fee_value: moneyInput(s.cancellation_fee_amount, decimals),
        no_show_fee_type: s.no_show_fee_type,
        no_show_fee_percent: percentInput(s.no_show_fee_bp),
        no_show_fee_value: moneyInput(s.no_show_fee_amount, decimals),
        fee_currency: s.fee_currency,
        requires_prepayment_default: s.requires_prepayment_default,
        one_way_extra_id: s.one_way_extra_id ? String(s.one_way_extra_id) : '',
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const set = (key: keyof typeof form, value: string | boolean) =>
        setForm((f) => ({ ...f, [key]: value }));

    const number = (key: keyof typeof form, label: string, hint?: string) => (
        <Field label={label} name={key} error={errors[key]} hint={hint}>
            <Input
                id={key}
                type="number"
                min={0}
                value={form[key] as string}
                onChange={(e) => set(key, e.target.value)}
            />
        </Field>
    );

    const fee = (kind: 'cancellation' | 'no_show', title: string) => {
        const type = form[`${kind}_fee_type`];

        return (
            <div className="grid gap-4 sm:grid-cols-2">
                <SelectField
                    label={title}
                    name={`${kind}_fee_type`}
                    options={options.feeTypes}
                    value={type}
                    onValueChange={(v) => set(`${kind}_fee_type`, v)}
                />
                {type === 'percent' && (
                    <Field
                        label="Percentagem do total (%)"
                        name={`${kind}_fee_percent`}
                        error={errors[`${kind}_fee_bp`]}
                    >
                        <Input
                            id={`${kind}_fee_percent`}
                            inputMode="decimal"
                            value={form[`${kind}_fee_percent`]}
                            onChange={(e) =>
                                set(`${kind}_fee_percent`, e.target.value)
                            }
                        />
                    </Field>
                )}
                {type === 'fixed' && (
                    <Field
                        label={`Valor (${form.fee_currency})`}
                        name={`${kind}_fee_value`}
                        error={errors[`${kind}_fee_amount`]}
                    >
                        <Input
                            id={`${kind}_fee_value`}
                            inputMode="decimal"
                            value={form[`${kind}_fee_value`]}
                            onChange={(e) =>
                                set(`${kind}_fee_value`, e.target.value)
                            }
                        />
                    </Field>
                )}
            </div>
        );
    };

    return (
        <section className="grid gap-6 rounded-xl border bg-card p-4 md:p-6">
            <h2 className="font-medium">Regras da delegação</h2>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {number(
                    'buffer_minutes',
                    'Margem entre alugueres (min)',
                    'Tempo para limpeza e inspecção depois da devolução.',
                )}
                {number(
                    'pending_hold_minutes',
                    'Prazo da reserva pendente (min)',
                    'Depois disto a pendente expira e liberta a viatura.',
                )}
                {number('min_advance_minutes', 'Antecedência mínima (min)')}
                {number('max_advance_days', 'Antecedência máxima (dias)')}
                {number(
                    'free_cancellation_hours',
                    'Cancelamento gratuito até (horas antes)',
                )}
                {number(
                    'no_show_after_minutes',
                    'Não comparência após (min)',
                    'Tempo depois da hora de levantamento.',
                )}
            </div>
            {fee('cancellation', 'Penalização de cancelamento')}
            {fee('no_show', 'Penalização de não comparência')}
            <div className="grid gap-4 sm:grid-cols-2">
                <SelectField
                    label="Moeda dos valores fixos"
                    name="fee_currency"
                    options={options.currencies}
                    value={form.fee_currency}
                    onValueChange={(v) => set('fee_currency', v)}
                />
                <SelectField
                    label="Extra de devolução noutra delegação"
                    name="one_way_extra_id"
                    required={false}
                    hint="Serve para avisar quando falta numa reserva com devolução noutra delegação."
                    error={errors.one_way_extra_id}
                    options={[
                        { value: NONE, label: 'Nenhum' },
                        ...options.extras,
                    ]}
                    value={form.one_way_extra_id || NONE}
                    onValueChange={(v) =>
                        set('one_way_extra_id', v === NONE ? '' : v)
                    }
                />
            </div>
            <div className="flex items-center gap-2">
                <Checkbox
                    id="requires_prepayment_default"
                    checked={form.requires_prepayment_default}
                    onCheckedChange={(v) =>
                        set('requires_prepayment_default', v === true)
                    }
                />
                <Label htmlFor="requires_prepayment_default">
                    Novas reservas exigem pré-pagamento ou garantia
                </Label>
            </div>
            <div>
                <Button
                    disabled={processing}
                    onClick={() =>
                        router.put(
                            reservationsRoutes.settings.update().url,
                            { ...form, branch_id: branchId },
                            {
                                preserveScroll: true,
                                onStart: () => setProcessing(true),
                                onFinish: () => setProcessing(false),
                                onSuccess: () => setErrors({}),
                                onError: setErrors,
                            },
                        )
                    }
                >
                    {processing && <Spinner />} Guardar regras
                </Button>
            </div>
        </section>
    );
}

function DiscountLimits({ limits }: { limits: Limit[] }) {
    const [values, setValues] = useState<Record<string, string>>(
        Object.fromEntries(
            limits.map((l) => [l.role, percentInput(l.max_bp) || '0']),
        ),
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    return (
        <section className="grid gap-4 rounded-xl border bg-card p-4 md:p-6">
            <div>
                <h2 className="font-medium">
                    Desconto manual máximo por papel
                </h2>
                <p className="text-sm text-muted-foreground">
                    Aplica-se em todas as delegações. 0 impede o desconto.
                </p>
            </div>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                {limits.map((l) => (
                    <Field
                        key={l.role}
                        label={`${l.label} (%)`}
                        name={`limit-${l.role}`}
                        error={errors[`limits.${l.role}`]}
                    >
                        <Input
                            id={`limit-${l.role}`}
                            inputMode="decimal"
                            value={values[l.role]}
                            onChange={(e) =>
                                setValues((v) => ({
                                    ...v,
                                    [l.role]: e.target.value,
                                }))
                            }
                        />
                    </Field>
                ))}
            </div>
            <div>
                <Button
                    disabled={processing}
                    onClick={() =>
                        router.put(
                            reservationsRoutes.discountLimits.update().url,
                            { limits: values },
                            {
                                preserveScroll: true,
                                onStart: () => setProcessing(true),
                                onFinish: () => setProcessing(false),
                                onSuccess: () => setErrors({}),
                                onError: setErrors,
                            },
                        )
                    }
                >
                    {processing && <Spinner />} Guardar limites
                </Button>
            </div>
        </section>
    );
}

ReservationSettings.layout = {
    breadcrumbs: [
        { title: 'Reservas', href: reservationsRoutes.index() },
        {
            title: 'Configuração',
            href: reservationsRoutes.settings.edit(),
        },
    ],
};

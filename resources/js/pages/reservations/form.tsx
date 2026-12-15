import { Head, router } from '@inertiajs/react';
import { CalendarCheck, Clock, Search } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import ReservationController from '@/actions/App/Modules/Reservations/Http/Controllers/ReservationController';
import { Field } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { BranchPicker, SelectField } from '@/components/pricing/fields';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatMoney, formatPercent } from '@/lib/format';
import customersRoutes from '@/routes/customers';
import reservationsRoutes from '@/routes/reservations';
import type { Option } from '@/types';
import { csrf } from './types';
import type { Eligibility, Quote } from './types';

type ExtraOption = {
    id: number;
    name: string;
    currency: string;
    max_quantity: number;
    charge_unit_label: string;
};

type Fleet = {
    categories: Option[];
    models: (Option & { category_id: string })[];
    vehicles: (Option & { category_id: string; model_id: string })[];
};

type Existing = {
    id: number;
    number: string;
    status: string;
    branch_id: string;
    customer: { id: number; name: string } | null;
    driver_id: string;
    return_branch_id: string;
    category_id: string;
    model_id: string;
    vehicle_id: string;
    pickup_at: string;
    return_at: string;
    extras: Record<string, number>;
    manual_discount_bp: number;
    discount_reason: string;
    requires_prepayment: boolean;
    notes: string;
};

type CustomerHit = {
    id: number;
    name: string;
    document: string | null;
    phone: string;
    status_label: string;
};

type CustomerInfo = {
    id: number;
    name: string;
    drivers: Option[];
    eligibility: Eligibility;
};

type Check = {
    available: boolean;
    errors: Record<string, string>;
    warnings: string[];
    quote: Quote | null;
};

const NONE = '__none__';

const percentText = (bp: number) =>
    bp > 0 ? (bp / 100).toString().replace('.', ',') : '';

export default function ReservationForm({
    reservation,
    branchId,
    branches,
    returnBranches,
    fleet,
    extras,
    decimals,
    settings,
    maxDiscountBp,
}: {
    reservation: Existing | null;
    branchId: string;
    branches: Option[];
    returnBranches: Option[];
    fleet: Fleet;
    extras: ExtraOption[];
    decimals: Record<string, number>;
    settings: {
        requires_prepayment_default: boolean;
        buffer_minutes: number;
        pending_hold_minutes: number;
    };
    maxDiscountBp: number;
}) {
    const editing = reservation !== null;
    const [customer, setCustomer] = useState<CustomerInfo | null>(null);
    const [form, setForm] = useState({
        customer_id: reservation?.customer?.id
            ? String(reservation.customer.id)
            : '',
        driver_id: reservation?.driver_id ?? '',
        return_branch_id: reservation?.return_branch_id ?? branchId,
        category_id: reservation?.category_id ?? '',
        model_id: reservation?.model_id ?? '',
        vehicle_id: reservation?.vehicle_id ?? '',
        pickup_at: reservation?.pickup_at ?? '',
        return_at: reservation?.return_at ?? '',
        manual_discount: percentText(reservation?.manual_discount_bp ?? 0),
        discount_reason: reservation?.discount_reason ?? '',
        requires_prepayment:
            reservation?.requires_prepayment ??
            settings.requires_prepayment_default,
        notes: reservation?.notes ?? '',
    });
    const [quantities, setQuantities] = useState<Record<string, number>>(
        reservation?.extras ?? {},
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [check, setCheck] = useState<Check | null>(null);
    const [checking, setChecking] = useState(false);
    const [processing, setProcessing] = useState(false);

    const set = <K extends keyof typeof form>(
        key: K,
        value: (typeof form)[K],
    ) => setForm((f) => ({ ...f, [key]: value }));

    const loadCustomer = (id: number) =>
        fetch(ReservationController.customer(id).url, {
            headers: { Accept: 'application/json' },
        })
            .then((r) => (r.ok ? r.json() : null))
            .then((c: CustomerInfo | null) => setCustomer(c));

    useEffect(() => {
        if (reservation?.customer) {
            void loadCustomer(reservation.customer.id);
        }
        // Só ao abrir a edição.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const models = fleet.models.filter(
        (m) => m.category_id === form.category_id,
    );
    const vehicles = fleet.vehicles.filter(
        (v) =>
            v.category_id === form.category_id &&
            (form.model_id === '' || v.model_id === form.model_id),
    );

    const payload = useMemo(
        () => ({
            ...form,
            branch_id: editing ? reservation.branch_id : branchId,
            reservation_id: reservation?.id ?? null,
            extras: quantities,
        }),
        [form, quantities, branchId, editing, reservation],
    );

    // Pré-visualização (RF-02): disponibilidade e preço com as mesmas regras da gravação.
    const ready =
        form.customer_id !== '' &&
        form.category_id !== '' &&
        form.pickup_at !== '' &&
        form.return_at !== '';
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
    useEffect(() => {
        if (!ready) {
            setCheck(null);

            return;
        }

        if (timer.current) {
            clearTimeout(timer.current);
        }

        timer.current = setTimeout(async () => {
            setChecking(true);

            try {
                const response = await fetch(
                    ReservationController.check().url,
                    {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-XSRF-TOKEN': csrf(),
                        },
                        body: JSON.stringify(payload),
                    },
                );
                const json = await response.json();

                if (response.ok) {
                    setCheck(json as Check);
                } else {
                    const errs = (json.errors ?? {}) as Record<
                        string,
                        string[]
                    >;
                    setCheck({
                        available: false,
                        warnings: [],
                        quote: null,
                        errors: Object.fromEntries(
                            Object.entries(errs).map(([k, v]) => [k, v[0]]),
                        ),
                    });
                }
            } finally {
                setChecking(false);
            }
        }, 500);

        return () => {
            if (timer.current) {
                clearTimeout(timer.current);
            }
        };
    }, [payload, ready]);

    const submit = (confirm: boolean) => {
        const options = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (e: Record<string, string>) => setErrors(e),
        };
        const data = { ...payload, confirm };

        if (editing) {
            const { branch_id: _b, customer_id: _c, ...rest } = data;
            void _b;
            void _c;
            router.put(
                ReservationController.update(reservation.id).url,
                rest,
                options,
            );
        } else {
            router.post(ReservationController.store().url, data, options);
        }
    };

    const discountBp = Math.round(
        parseFloat(form.manual_discount.replace(',', '.') || '0') * 100,
    );
    const quote = check?.quote ?? null;
    const money = (v: number) =>
        quote
            ? formatMoney(v, quote.currency, decimals[quote.currency] ?? 2)
            : '';
    const err = (key: string) => errors[key] ?? check?.errors[key];
    const generalErrors = check
        ? Object.entries(check.errors)
              .filter(([k]) =>
                  ['quote', 'reservation', 'extras', 'customer_id'].includes(k),
              )
              .map(([, v]) => v)
        : [];

    return (
        <>
            <Head
                title={
                    editing
                        ? `Alterar reserva ${reservation.number}`
                        : 'Nova reserva'
                }
            />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={
                        editing
                            ? `Alterar reserva ${reservation.number}`
                            : 'Nova reserva'
                    }
                    description={`Margem entre alugueres: ${settings.buffer_minutes} min. Uma reserva pendente segura a viatura durante ${Math.round(settings.pending_hold_minutes / 60)} h.`}
                    actions={
                        !editing && (
                            <BranchPicker
                                url={reservationsRoutes.create().url}
                                value={branchId}
                                branches={branches}
                            />
                        )
                    }
                />

                <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]">
                    <div className="grid content-start gap-6">
                        <section className="grid gap-4 rounded-xl border bg-card p-4 md:p-6">
                            <h2 className="font-medium">Cliente</h2>
                            {editing ? (
                                <p className="text-sm">
                                    {reservation.customer?.name ?? '-'}
                                </p>
                            ) : (
                                <CustomerSearch
                                    branchId={branchId}
                                    selected={customer}
                                    error={err('customer_id')}
                                    onSelect={(id) => {
                                        set(
                                            'customer_id',
                                            id ? String(id) : '',
                                        );
                                        set('driver_id', '');
                                        setCustomer(null);

                                        if (id) {
                                            void loadCustomer(id);
                                        }
                                    }}
                                />
                            )}
                            {customer &&
                                (customer.eligibility.reasons.length > 0 ||
                                    customer.eligibility.warnings.length >
                                        0) && (
                                    <ul
                                        className={`list-disc rounded-lg border p-3 pl-7 text-sm ${customer.eligibility.eligible ? 'border-warning/40 bg-warning/10' : 'border-destructive/40 bg-destructive/10'}`}
                                    >
                                        {[
                                            ...customer.eligibility.reasons,
                                            ...customer.eligibility.warnings,
                                        ].map((r) => (
                                            <li key={r}>{r}</li>
                                        ))}
                                    </ul>
                                )}
                            {customer && customer.drivers.length > 0 && (
                                <SelectField
                                    label="Condutor"
                                    name="driver_id"
                                    required={false}
                                    hint="Opcional na reserva; obrigatório no contrato."
                                    error={err('driver_id')}
                                    options={[
                                        { value: NONE, label: 'Sem condutor' },
                                        ...customer.drivers,
                                    ]}
                                    value={form.driver_id || NONE}
                                    onValueChange={(v) =>
                                        set('driver_id', v === NONE ? '' : v)
                                    }
                                />
                            )}
                        </section>

                        <section className="grid gap-4 rounded-xl border bg-card p-4 sm:grid-cols-2 md:p-6">
                            <h2 className="font-medium sm:col-span-2">
                                Período e viatura
                            </h2>
                            <Field
                                label="Levantamento"
                                name="pickup_at"
                                error={err('pickup_at')}
                            >
                                <Input
                                    id="pickup_at"
                                    type="datetime-local"
                                    required
                                    value={form.pickup_at}
                                    onChange={(e) =>
                                        set('pickup_at', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Devolução"
                                name="return_at"
                                error={err('return_at')}
                            >
                                <Input
                                    id="return_at"
                                    type="datetime-local"
                                    required
                                    value={form.return_at}
                                    onChange={(e) =>
                                        set('return_at', e.target.value)
                                    }
                                />
                            </Field>
                            <SelectField
                                label="Delegação de devolução"
                                name="return_branch_id"
                                error={err('return_branch_id')}
                                options={returnBranches}
                                value={form.return_branch_id}
                                onValueChange={(v) =>
                                    set('return_branch_id', v)
                                }
                            />
                            <SelectField
                                label="Categoria"
                                name="category_id"
                                error={err('category_id')}
                                options={fleet.categories}
                                value={form.category_id}
                                onValueChange={(v) => {
                                    set('category_id', v);
                                    set('model_id', '');
                                    set('vehicle_id', '');
                                }}
                            />
                            <SelectField
                                key={`m-${form.category_id}`}
                                label="Modelo"
                                name="model_id"
                                required={false}
                                hint="Opcional. Sem modelo, serve qualquer viatura da categoria."
                                error={err('model_id')}
                                options={[
                                    { value: NONE, label: 'Qualquer modelo' },
                                    ...models,
                                ]}
                                value={form.model_id || NONE}
                                onValueChange={(v) => {
                                    set('model_id', v === NONE ? '' : v);
                                    set('vehicle_id', '');
                                }}
                            />
                            <SelectField
                                key={`v-${form.category_id}-${form.model_id}`}
                                label="Viatura"
                                name="vehicle_id"
                                required={false}
                                hint="Opcional. Pode ser escolhida no levantamento."
                                error={err('vehicle_id')}
                                options={[
                                    { value: NONE, label: 'Atribuir depois' },
                                    ...vehicles,
                                ]}
                                value={form.vehicle_id || NONE}
                                onValueChange={(v) =>
                                    set('vehicle_id', v === NONE ? '' : v)
                                }
                            />
                        </section>

                        {extras.length > 0 && (
                            <section className="grid gap-3 rounded-xl border bg-card p-4 md:p-6">
                                <h2 className="font-medium">Extras</h2>
                                {extras.map((x) => (
                                    <div
                                        key={x.id}
                                        className="flex items-center justify-between gap-3 text-sm"
                                    >
                                        <Label htmlFor={`extra-${x.id}`}>
                                            {x.name}
                                            <span className="ml-1 font-normal text-muted-foreground">
                                                ({x.charge_unit_label})
                                            </span>
                                        </Label>
                                        <Input
                                            id={`extra-${x.id}`}
                                            type="number"
                                            min={0}
                                            max={x.max_quantity}
                                            className="w-20"
                                            value={quantities[x.id] ?? 0}
                                            onChange={(e) =>
                                                setQuantities((q) => ({
                                                    ...q,
                                                    [x.id]: Number(
                                                        e.target.value,
                                                    ),
                                                }))
                                            }
                                        />
                                    </div>
                                ))}
                                {err('extras') && (
                                    <p className="text-sm text-destructive">
                                        {err('extras')}
                                    </p>
                                )}
                            </section>
                        )}

                        <section className="grid gap-4 rounded-xl border bg-card p-4 sm:grid-cols-2 md:p-6">
                            <h2 className="font-medium sm:col-span-2">
                                Condições
                            </h2>
                            <Field
                                label="Desconto manual (%)"
                                name="manual_discount"
                                optional
                                hint={
                                    maxDiscountBp > 0
                                        ? `Máximo para o seu perfil: ${formatPercent(maxDiscountBp)}.`
                                        : 'O seu perfil não pode aplicar descontos.'
                                }
                                error={err('manual_discount_bp')}
                            >
                                <Input
                                    id="manual_discount"
                                    inputMode="decimal"
                                    disabled={
                                        maxDiscountBp === 0 &&
                                        (reservation?.manual_discount_bp ??
                                            0) === 0
                                    }
                                    value={form.manual_discount}
                                    onChange={(e) =>
                                        set('manual_discount', e.target.value)
                                    }
                                />
                            </Field>
                            {discountBp > 0 && (
                                <Field
                                    label="Justificação do desconto"
                                    name="discount_reason"
                                    error={err('discount_reason')}
                                >
                                    <Input
                                        id="discount_reason"
                                        maxLength={500}
                                        value={form.discount_reason}
                                        onChange={(e) =>
                                            set(
                                                'discount_reason',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            )}
                            <div className="flex items-center gap-2 sm:col-span-2">
                                <Checkbox
                                    id="requires_prepayment"
                                    checked={form.requires_prepayment}
                                    onCheckedChange={(v) =>
                                        set('requires_prepayment', v === true)
                                    }
                                />
                                <Label htmlFor="requires_prepayment">
                                    Exige pré-pagamento ou garantia
                                </Label>
                            </div>
                            <Field
                                label="Notas internas"
                                name="notes"
                                optional
                                className="sm:col-span-2"
                                error={err('notes')}
                            >
                                <textarea
                                    id="notes"
                                    rows={3}
                                    maxLength={2000}
                                    className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                    value={form.notes}
                                    onChange={(e) =>
                                        set('notes', e.target.value)
                                    }
                                />
                            </Field>
                        </section>
                    </div>

                    <aside className="grid content-start gap-4 lg:sticky lg:top-4">
                        <section className="grid gap-3 rounded-xl border bg-card p-4 md:p-6">
                            <div className="flex items-center justify-between">
                                <h2 className="font-medium">Resumo</h2>
                                {checking && <Spinner />}
                            </div>

                            {!ready && (
                                <p className="text-sm text-muted-foreground">
                                    Escolha o cliente, a categoria e as datas
                                    para ver a disponibilidade e o preço.
                                </p>
                            )}

                            {check && (
                                <p
                                    className={`rounded-lg px-3 py-2 text-sm font-medium ${check.available ? 'bg-success/12 text-success' : 'bg-destructive/10 text-destructive'}`}
                                >
                                    {check.available
                                        ? 'Há viatura disponível para este período.'
                                        : (check.errors.category_id ??
                                          check.errors.model_id ??
                                          check.errors.vehicle_id ??
                                          'Verifique os dados indicados.')}
                                </p>
                            )}

                            {generalErrors.map((e) => (
                                <p key={e} className="text-sm text-destructive">
                                    {e}
                                </p>
                            ))}

                            {check?.warnings.map((w) => (
                                <p
                                    key={w}
                                    className="rounded-lg bg-warning/15 px-3 py-2 text-sm"
                                >
                                    {w}
                                </p>
                            ))}

                            {quote && (
                                <>
                                    <ul className="grid gap-1 text-sm">
                                        {quote.lines.map((l, i) => (
                                            <li
                                                key={i}
                                                className="flex justify-between gap-3"
                                            >
                                                <span>{l.description}</span>
                                                <span className="tabular-nums">
                                                    {money(l.gross)}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                    <dl className="grid gap-1 border-t pt-3 text-sm">
                                        <div className="flex justify-between">
                                            <dt>Imposto incluído</dt>
                                            <dd className="tabular-nums">
                                                {money(quote.tax_total)}
                                            </dd>
                                        </div>
                                        <div className="flex justify-between text-base font-semibold">
                                            <dt>Total</dt>
                                            <dd className="tabular-nums">
                                                {money(quote.total)}
                                            </dd>
                                        </div>
                                        <div className="flex justify-between text-muted-foreground">
                                            <dt>Caução</dt>
                                            <dd className="tabular-nums">
                                                {money(quote.deposit)}
                                            </dd>
                                        </div>
                                        <div className="flex justify-between text-muted-foreground">
                                            <dt>Quilometragem</dt>
                                            <dd>
                                                {quote.mileage.unlimited
                                                    ? 'Ilimitada'
                                                    : `${quote.mileage.included_km} km incluídos`}
                                            </dd>
                                        </div>
                                    </dl>
                                    <p className="text-xs text-muted-foreground">
                                        Tarifário {quote.rate_plan.code}
                                        {quote.agreement &&
                                            `, acordo ${quote.agreement.code}`}
                                        . O preço fica fixo na confirmação.
                                    </p>
                                </>
                            )}
                        </section>

                        <div className="grid gap-2">
                            {editing ? (
                                <Button
                                    disabled={processing}
                                    onClick={() => submit(false)}
                                >
                                    {processing && <Spinner />} Guardar
                                    alterações
                                </Button>
                            ) : (
                                <>
                                    <Button
                                        disabled={processing}
                                        onClick={() => submit(true)}
                                    >
                                        {processing ? (
                                            <Spinner />
                                        ) : (
                                            <CalendarCheck />
                                        )}{' '}
                                        Confirmar reserva
                                    </Button>
                                    <Button
                                        variant="outline"
                                        disabled={processing}
                                        onClick={() => submit(false)}
                                    >
                                        <Clock /> Guardar como pendente
                                    </Button>
                                </>
                            )}
                            {(errors.reservation ?? errors.branch_id) && (
                                <p className="text-sm text-destructive">
                                    {errors.reservation ?? errors.branch_id}
                                </p>
                            )}
                        </div>
                    </aside>
                </div>
            </div>
        </>
    );
}

function CustomerSearch({
    branchId,
    selected,
    error,
    onSelect,
}: {
    branchId: string;
    selected: CustomerInfo | null;
    error?: string;
    onSelect: (id: number | null) => void;
}) {
    const [term, setTerm] = useState('');
    const [hits, setHits] = useState<CustomerHit[]>([]);
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        if (term.trim().length < 2) {
            setHits([]);

            return;
        }

        const t = setTimeout(async () => {
            setLoading(true);

            try {
                const url = `${customersRoutes.lookup().url}?${new URLSearchParams({ q: term, branch: branchId })}`;
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                });
                const json = await response.json();
                setHits((json.data ?? []) as CustomerHit[]);
            } finally {
                setLoading(false);
            }
        }, 300);

        return () => clearTimeout(t);
    }, [term, branchId]);

    if (selected) {
        return (
            <div className="flex items-center justify-between gap-3 rounded-lg border p-3">
                <span className="font-medium">{selected.name}</span>
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => onSelect(null)}
                >
                    Trocar
                </Button>
            </div>
        );
    }

    return (
        <Field
            label="Pesquisar cliente"
            name="customer_search"
            error={error}
            hint="Nome, documento, NIF ou telefone (clientes desta delegação)."
        >
            <div className="relative">
                <Search className="absolute top-2.5 left-3 size-4 text-muted-foreground" />
                <Input
                    id="customer_search"
                    className="pl-9"
                    value={term}
                    onChange={(e) => setTerm(e.target.value)}
                />
                {loading && <Spinner className="absolute top-2.5 right-3" />}
            </div>
            {hits.length > 0 && (
                <ul className="divide-y rounded-lg border">
                    {hits.map((h) => (
                        <li key={h.id}>
                            <button
                                type="button"
                                className="flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-muted"
                                onClick={() => {
                                    onSelect(h.id);
                                    setTerm('');
                                    setHits([]);
                                }}
                            >
                                <span>
                                    <span className="font-medium">
                                        {h.name}
                                    </span>
                                    <span className="ml-2 font-mono text-xs text-muted-foreground">
                                        {h.document ?? h.phone}
                                    </span>
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {h.status_label}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </Field>
    );
}

ReservationForm.layout = {
    breadcrumbs: [{ title: 'Reservas', href: reservationsRoutes.index() }],
};

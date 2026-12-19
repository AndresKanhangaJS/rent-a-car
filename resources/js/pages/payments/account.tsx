import { Head, Link, router } from '@inertiajs/react';
import { Ban, Plus, Printer } from 'lucide-react';
import { useMemo, useState } from 'react';
import PaymentController from '@/actions/App/Modules/Payments/Http/Controllers/PaymentController';
import { Field } from '@/components/form-field';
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
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime, formatMoney, moneyInput } from '@/lib/format';
import rentalsRoutes from '@/routes/rentals';
import reservationsRoutes from '@/routes/reservations';
import type { Option } from '@/types';
import type { AccountSummary, EntryRow } from './types';
import { balanceText, entryTone, signedMoney } from './types';

type Entry = EntryRow & {
    notes: string | null;
    voided_by: string | null;
    void_reason: string | null;
    voidable: boolean;
};

type Account = AccountSummary & {
    branch: string;
    return_branch: string | null;
    customer: string;
    entries: Entry[];
};

type Reservation = {
    id: number;
    number: string;
    status_label: string;
    confirmed: boolean;
    currency: string;
    total: number;
    requires_prepayment: boolean;
    penalty_amount: number | null;
    penalty_currency: string | null;
    customer: string;
};

type Form = {
    type: string;
    amount: string;
    method: string;
    reference: string;
    notes: string;
    branch_id: string;
};

/** Spec Pagamentos RF-01 a RF-09: conta de um contrato ou de uma reserva. */
export default function PaymentAccount({
    account: a,
    reservation: r,
    otherAccounts = [],
    branches,
    methods,
    types,
    decimals,
    can,
}: {
    account: Account | null;
    reservation: Reservation | null;
    otherAccounts?: AccountSummary[];
    branches: Option[];
    methods: Option[];
    types: Option[];
    decimals: Record<string, number>;
    can: { create: boolean; refund: boolean; void: boolean };
}) {
    const currency = a?.currency ?? r?.currency ?? 'AOA';
    const d = decimals[currency] ?? 2;
    const money = (v: number) => formatMoney(v, currency, d);

    const canPay = can.create && (a !== null || (r?.confirmed ?? false));
    const typeOptions: Option[] =
        types.length > 0 ? types : [{ value: 'payment', label: 'Pagamento' }];

    const suggested = (type: string): number => {
        if (a === null) {
            return r !== null ? r.total : 0;
        }

        switch (type) {
            case 'deposit_out':
                return a.deposit_held;
            case 'deposit_applied':
                return a.applicable;
            case 'refund':
                return a.credit;
            default:
                return Math.max(0, a.balance);
        }
    };

    const blank = (type = 'payment'): Form => ({
        type,
        amount: suggested(type) > 0 ? moneyInput(suggested(type), d) : '',
        method: '',
        reference: '',
        notes: '',
        branch_id: branches[0]?.value ?? '',
    });

    const [form, setForm] = useState<Form | null>(null);
    const [voiding, setVoiding] = useState<Entry | null>(null);
    const [reason, setReason] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const methodOptions = useMemo(
        () =>
            methods.filter(
                (m) =>
                    m.value !== 'card_preauth' || form?.type === 'deposit_out',
            ),
        [methods, form?.type],
    );

    const submit = () => {
        if (form === null) {
            return;
        }

        const url =
            a !== null
                ? PaymentController.store(a.id).url
                : PaymentController.storeReservation(r!.id).url;
        const data = {
            ...form,
            method: form.type === 'deposit_applied' ? '' : form.method,
        };

        router.post(url, data as never, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => {
                setErrors({});
                setForm(null);
            },
            onError: setErrors,
        });
    };

    const submitVoid = () => {
        if (voiding === null) {
            return;
        }

        router.post(
            PaymentController.void(voiding.id).url,
            { reason },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => {
                    setErrors({});
                    setVoiding(null);
                    setReason('');
                },
                onError: setErrors,
            },
        );
    };

    const title =
        a !== null ? `${a.kind_label} ${a.number}` : `Reserva ${r?.number}`;
    const documentHref =
        a?.contract_id != null
            ? rentalsRoutes.show(a.contract_id)
            : (a?.reservation_id ?? r?.id) != null
              ? reservationsRoutes.show((a?.reservation_id ?? r?.id)!)
              : null;
    const balance = a !== null ? balanceText(a, decimals) : null;
    // Y3: contrato devolvido ou fechado com saldo e caução disponível.
    const settle =
        a !== null &&
        a.kind === 'contract' &&
        a.applicable > 0 &&
        can.create &&
        types.some((t) => t.value === 'deposit_applied');

    return (
        <>
            <Head title={`Pagamentos ${a?.number ?? r?.number ?? ''}`} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={`Pagamentos de ${a?.customer ?? r?.customer ?? '-'}`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {canPay && (
                                <Button onClick={() => setForm(blank())}>
                                    <Plus /> Registar movimento
                                </Button>
                            )}
                            {documentHref && (
                                <Button variant="outline" asChild>
                                    <Link href={documentHref}>
                                        Ver documento
                                    </Link>
                                </Button>
                            )}
                        </div>
                    }
                />

                {errors.entry && (
                    <p className="rounded-xl border border-destructive/40 bg-destructive/10 p-4 text-sm">
                        {errors.entry}
                    </p>
                )}

                {settle && a !== null && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-500/40 bg-amber-500/10 p-4 text-sm">
                        <p>
                            Saldo de {money(Math.max(0, a.balance))} e caução
                            disponível de {money(a.deposit_held)}. Pode usar a
                            caução para abater o saldo e devolver o resto, ou
                            receber o saldo e devolver a caução.
                        </p>
                        <Button
                            size="sm"
                            onClick={() => setForm(blank('deposit_applied'))}
                        >
                            Usar caução ({money(a.applicable)})
                        </Button>
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-3">
                    <section className="rounded-xl border bg-card p-4 md:p-6">
                        <h2 className="mb-4 font-medium">Resumo</h2>
                        {a === null && r !== null ? (
                            <dl className="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                                <dt className="text-muted-foreground">
                                    Estado
                                </dt>
                                <dd className="text-right">{r.status_label}</dd>
                                <dt className="text-muted-foreground">
                                    Total da reserva
                                </dt>
                                <dd className="text-right tabular-nums">
                                    {money(r.total)}
                                </dd>
                                <dt className="text-muted-foreground">
                                    Pré-pagamento
                                </dt>
                                <dd className="text-right">
                                    {r.requires_prepayment ? (
                                        <StatusBadge tone="warning">
                                            Em falta
                                        </StatusBadge>
                                    ) : (
                                        'Não exigido'
                                    )}
                                </dd>
                                <dt className="text-muted-foreground">
                                    Movimentos
                                </dt>
                                <dd className="text-right">Nenhum</dd>
                            </dl>
                        ) : (
                            a !== null && (
                                <dl className="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                                    <dt className="text-muted-foreground">
                                        {a.kind === 'contract' && !a.final
                                            ? 'Valor previsto'
                                            : 'Valor devido'}
                                    </dt>
                                    <dd className="text-right tabular-nums">
                                        {a.kind === 'reservation' && !a.final
                                            ? r !== null
                                                ? `${money(r.total)} (reserva)`
                                                : '-'
                                            : money(a.amount)}
                                    </dd>
                                    <dt className="text-muted-foreground">
                                        Pago
                                    </dt>
                                    <dd className="text-right tabular-nums">
                                        {money(a.paid)}
                                    </dd>
                                    {a.kind === 'contract' && (
                                        <>
                                            <dt className="text-muted-foreground">
                                                Caução utilizada
                                            </dt>
                                            <dd className="text-right tabular-nums">
                                                {money(a.applied)}
                                            </dd>
                                            <dt className="text-muted-foreground">
                                                Caução disponível
                                            </dt>
                                            <dd className="text-right tabular-nums">
                                                {money(a.deposit_held)}
                                            </dd>
                                        </>
                                    )}
                                    {balance &&
                                        !(
                                            a.kind === 'reservation' && !a.final
                                        ) && (
                                            <>
                                                <dt className="text-muted-foreground">
                                                    Saldo
                                                </dt>
                                                <dd className="flex items-center justify-end gap-2 tabular-nums">
                                                    <StatusBadge
                                                        tone={balance.tone}
                                                    >
                                                        {balance.label}
                                                    </StatusBadge>
                                                    {balance.value}
                                                </dd>
                                            </>
                                        )}
                                    {a.kind === 'reservation' &&
                                        !a.final &&
                                        r !== null && (
                                            <>
                                                <dt className="text-muted-foreground">
                                                    Falta pagar
                                                </dt>
                                                <dd className="text-right tabular-nums">
                                                    {money(
                                                        Math.max(
                                                            0,
                                                            r.total - a.paid,
                                                        ),
                                                    )}
                                                </dd>
                                            </>
                                        )}
                                    <dt className="text-muted-foreground">
                                        Delegação
                                    </dt>
                                    <dd className="text-right">
                                        {a.branch}
                                        {a.return_branch &&
                                            a.return_branch !== a.branch &&
                                            ` / ${a.return_branch}`}
                                    </dd>
                                </dl>
                            )
                        )}
                        {r?.penalty_amount != null && r.penalty_amount > 0 && (
                            <p className="mt-4 text-sm text-muted-foreground">
                                Penalização:{' '}
                                {formatMoney(
                                    r.penalty_amount,
                                    r.penalty_currency ?? currency,
                                    decimals[r.penalty_currency ?? currency] ??
                                        2,
                                )}
                                .
                            </p>
                        )}
                        {otherAccounts.map((o) => (
                            <p
                                key={o.id}
                                className="mt-2 text-sm text-muted-foreground"
                            >
                                {o.kind_label}:{' '}
                                {balanceText(o, decimals).label.toLowerCase()}{' '}
                                {balanceText(o, decimals).value}.
                            </p>
                        ))}
                        {r !== null && !r.confirmed && a === null && (
                            <p className="mt-4 text-sm text-muted-foreground">
                                O pré-pagamento regista-se em reservas
                                confirmadas.
                            </p>
                        )}
                    </section>

                    <section className="rounded-xl border bg-card lg:col-span-2">
                        <h2 className="p-4 font-medium md:px-6">Movimentos</h2>
                        {a === null || a.entries.length === 0 ? (
                            <p className="px-4 pb-6 text-sm text-muted-foreground md:px-6">
                                Ainda não há movimentos.
                            </p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Número</TableHead>
                                        <TableHead>Tipo</TableHead>
                                        <TableHead className="hidden md:table-cell">
                                            Forma
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Valor
                                        </TableHead>
                                        <TableHead />
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {a.entries.map((e) => (
                                        <TableRow
                                            key={e.id}
                                            className={
                                                e.status === 'voided'
                                                    ? 'text-muted-foreground line-through'
                                                    : undefined
                                            }
                                        >
                                            <TableCell>
                                                <div className="font-mono text-sm">
                                                    {e.number}
                                                </div>
                                                <div className="text-xs text-muted-foreground no-underline">
                                                    {formatDateTime(
                                                        e.received_at,
                                                    )}
                                                    , {e.created_by}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    tone={
                                                        e.status === 'voided'
                                                            ? 'neutral'
                                                            : entryTone[e.type]
                                                    }
                                                >
                                                    {e.status === 'voided'
                                                        ? `${e.type_label} (anulado)`
                                                        : e.type_label}
                                                </StatusBadge>
                                                {e.void_reason && (
                                                    <div className="mt-1 text-xs">
                                                        {e.void_reason} (
                                                        {e.voided_by})
                                                    </div>
                                                )}
                                                {e.notes && (
                                                    <div className="mt-1 text-xs text-muted-foreground">
                                                        {e.notes}
                                                    </div>
                                                )}
                                            </TableCell>
                                            <TableCell className="hidden text-sm md:table-cell">
                                                {e.method ?? '-'}
                                                {e.reference && (
                                                    <div className="text-xs text-muted-foreground">
                                                        {e.reference}
                                                    </div>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right text-sm tabular-nums">
                                                {signedMoney(e, decimals)}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <div className="flex justify-end gap-1">
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        asChild
                                                    >
                                                        <a
                                                            href={
                                                                PaymentController.print(
                                                                    e.id,
                                                                ).url
                                                            }
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            aria-label="Imprimir comprovativo"
                                                        >
                                                            <Printer />
                                                        </a>
                                                    </Button>
                                                    {can.void && e.voidable && (
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label="Anular movimento"
                                                            onClick={() =>
                                                                setVoiding(e)
                                                            }
                                                        >
                                                            <Ban />
                                                        </Button>
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </section>
                </div>
            </div>

            <Dialog
                open={form !== null}
                onOpenChange={(open) => !open && setForm(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Registar movimento</DialogTitle>
                        <DialogDescription>
                            Valores em {currency}. O comprovativo é interno e
                            não substitui recibo nem factura.
                        </DialogDescription>
                    </DialogHeader>
                    {form !== null && (
                        <div className="grid gap-4">
                            {typeOptions.length > 1 && (
                                <SimpleSelect
                                    id="type"
                                    label="Tipo"
                                    value={form.type}
                                    options={typeOptions}
                                    onChange={(type) => setForm(blank(type))}
                                    error={errors.type}
                                />
                            )}
                            <Field
                                label={`Valor (${currency})`}
                                name="amount"
                                error={errors.amount}
                            >
                                <Input
                                    id="amount"
                                    inputMode="decimal"
                                    value={form.amount}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            amount: e.target.value,
                                        })
                                    }
                                />
                            </Field>
                            {form.type !== 'deposit_applied' && (
                                <>
                                    <SimpleSelect
                                        id="method"
                                        label="Forma"
                                        value={form.method}
                                        options={methodOptions}
                                        onChange={(method) =>
                                            setForm({ ...form, method })
                                        }
                                        error={errors.method}
                                    />
                                    <Field
                                        label="Referência do comprovativo"
                                        name="reference"
                                        error={errors.reference}
                                        optional={form.method === 'cash'}
                                    >
                                        <Input
                                            id="reference"
                                            maxLength={100}
                                            value={form.reference}
                                            onChange={(e) =>
                                                setForm({
                                                    ...form,
                                                    reference: e.target.value,
                                                })
                                            }
                                        />
                                    </Field>
                                </>
                            )}
                            {branches.length > 1 && (
                                <SimpleSelect
                                    id="branch_id"
                                    label="Delegação"
                                    value={form.branch_id}
                                    options={branches}
                                    onChange={(branch_id) =>
                                        setForm({ ...form, branch_id })
                                    }
                                    error={errors.branch_id}
                                />
                            )}
                            <Field
                                label={
                                    form.type === 'refund'
                                        ? 'Motivo do reembolso'
                                        : 'Observação'
                                }
                                name="notes"
                                error={errors.notes}
                                optional={form.type !== 'refund'}
                            >
                                <Textarea
                                    id="notes"
                                    maxLength={500}
                                    value={form.notes}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            notes: e.target.value,
                                        })
                                    }
                                />
                            </Field>
                        </div>
                    )}
                    <DialogFooter className="gap-2">
                        <Button variant="outline" onClick={() => setForm(null)}>
                            Voltar
                        </Button>
                        <Button disabled={processing} onClick={submit}>
                            Registar
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog
                open={voiding !== null}
                onOpenChange={(open) => !open && setVoiding(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Anular {voiding?.number}</DialogTitle>
                        <DialogDescription>
                            Só se anulam movimentos do próprio dia. Depois
                            disso, registe o movimento contrário.
                        </DialogDescription>
                    </DialogHeader>
                    <Field label="Motivo" name="reason" error={errors.reason}>
                        <Textarea
                            id="reason"
                            maxLength={500}
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                        />
                    </Field>
                    <DialogFooter className="gap-2">
                        <Button
                            variant="outline"
                            onClick={() => setVoiding(null)}
                        >
                            Voltar
                        </Button>
                        <Button
                            variant="destructive"
                            disabled={processing}
                            onClick={submitVoid}
                        >
                            Anular
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

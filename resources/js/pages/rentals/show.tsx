import { Head, Link, router } from '@inertiajs/react';
import {
    Ban,
    CalendarPlus,
    CheckCircle2,
    KeyRound,
    Plus,
    Printer,
    Repeat,
    Save,
    Trash2,
    Undo2,
} from 'lucide-react';
import { useState } from 'react';
import RentalActionController from '@/actions/App/Modules/Rentals/Http/Controllers/RentalActionController';
import { Field } from '@/components/form-field';
import { BalancePanel } from '@/components/payments/balance-panel';
import { PageHeader } from '@/components/page-header';
import {
    fuelLabel,
    fuelLevels,
    SimpleSelect,
} from '@/components/rentals/fields';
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
import type { AccountSummary } from '@/pages/payments/types';
import paymentsRoutes from '@/routes/payments';
import { Spinner } from '@/components/ui/spinner';
import {
    formatDateTime,
    formatKm,
    formatMoney,
    formatPercent,
} from '@/lib/format';
import customersRoutes from '@/routes/customers';
import rentalsRoutes from '@/routes/rentals';
import reservationsRoutes from '@/routes/reservations';
import type { Option } from '@/types';
import type { Quote } from '../reservations/types';
import { statusTone } from './types';
import type { ContractStatus, Settlement } from './types';

type Contract = {
    id: number;
    number: string;
    status: ContractStatus;
    status_label: string;
    late: boolean;
    branch: string;
    return_branch: string;
    actual_return_branch: string | null;
    one_way: boolean;
    reservation_id: number | null;
    customer: { id: number; name: string; email: string | null } | null;
    driver: string | null;
    additional_drivers: string[];
    reserved_category: string;
    category: string;
    vehicle: string | null;
    upgrade_reason: string | null;
    expected_return_at: string;
    original_return_at: string;
    expected_return_local: string;
    checked_out_at: string | null;
    out_km: number | null;
    out_fuel: number | null;
    checked_in_at: string | null;
    return_time_reason: string | null;
    in_km: number | null;
    in_fuel: number | null;
    km_driven: number | null;
    currency: string | null;
    quote: Quote | null;
    prices_include_tax: boolean;
    deposit_amount: number | null;
    deposit_method: string | null;
    deposit_reference: string | null;
    settlement: Settlement | null;
    total: number | null;
    closed_at: string | null;
    cancelled_at: string | null;
    cancel_reason: string | null;
    notes: string | null;
    created_by: string;
    created_at: string;
};

type Damage = {
    id: number;
    stage: 'out' | 'in';
    zone: string;
    type: string;
    severity: string;
    description: string | null;
    amount: number | null;
    status: 'recorded' | 'pending' | 'assessed';
    status_label: string;
    vehicle: string | null;
};

type Adjustment = { kind: string; amount: string; reason: string };

export default function RentalShow({
    contract: c,
    damages,
    checklist,
    extensions,
    swaps,
    adjustments,
    options,
    maxAdjustmentBp,
    history,
    payments,
    decimals,
    can,
}: {
    payments: { account: AccountSummary | null } | null;
    contract: Contract;
    damages: Damage[];
    checklist: {
        item_id: number;
        item: string;
        stage: 'out' | 'in';
        present: boolean;
        note: string | null;
        amount: number | null;
        status: 'accepted' | 'pending' | 'assessed' | null;
        status_label: string | null;
    }[];
    extensions: {
        previous_return_at: string;
        new_return_at: string;
        previous_total: number;
        new_total: number;
        kept_previous_price: boolean;
    }[];
    swaps: {
        from: string;
        to: string;
        from_km: number;
        to_km: number;
        reason: string;
        created_at: string;
    }[];
    adjustments: { kind: string; amount: number; reason: string }[];
    options: {
        swapVehicles: Option[];
        returnStatuses: (Option & { requires_reason: boolean })[];
        adjustmentKinds: Option[];
    };
    maxAdjustmentBp: number;
    history: {
        id: number;
        event: string | null;
        description: string;
        causer: string | null;
        created_at: string;
    }[];
    decimals: Record<string, number>;
    can: {
        check_out: boolean;
        cancel: boolean;
        extend: boolean;
        swap: boolean;
        check_in: boolean;
        close: boolean;
        approve: boolean;
    };
}) {
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [dialog, setDialog] = useState<'extend' | 'swap' | 'cancel' | null>(
        null,
    );
    const [newReturn, setNewReturn] = useState(c.expected_return_local);
    const [reason, setReason] = useState('');
    const [swap, setSwap] = useState({
        vehicle_id: '',
        from_km: '',
        from_fuel: c.out_fuel !== null ? String(c.out_fuel) : '4',
        from_status_id: '',
        status_reason: '',
        to_km: '',
        to_fuel: '4',
        reason: '',
    });
    const [amounts, setAmounts] = useState<Record<number, string>>({});
    const [itemAmounts, setItemAmounts] = useState<Record<number, string>>({});
    const [newAdjustments, setNewAdjustments] = useState<Adjustment[]>([]);

    const currency = c.currency ?? 'AOA';
    const money = (v: number | null | undefined) =>
        formatMoney(v, currency, decimals[currency] ?? 2);
    const post = (
        url: string,
        data: Record<string, unknown>,
        onSuccess?: () => void,
    ) =>
        router.post(url, data as never, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => {
                setErrors({});
                onSuccess?.();
            },
            onError: setErrors,
        });

    const pending = [
        ...damages.filter((d) => d.stage === 'in' && d.status === 'pending'),
        ...checklist.filter((m) => m.stage === 'in' && m.status === 'pending'),
    ];
    const lines = c.settlement?.lines ?? c.quote?.lines ?? [];
    const swapStatus = options.returnStatuses.find(
        (s) => s.value === swap.from_status_id,
    );
    const topError =
        errors.contract ??
        errors.vehicle ??
        errors.damages ??
        errors.checklist ??
        errors.adjustments ??
        errors.settlement ??
        errors.category_id;

    return (
        <>
            <Head title={`Contrato ${c.number}`} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={`Contrato ${c.number}`}
                    description={`${c.branch}, aberto por ${c.created_by} em ${formatDateTime(c.created_at)}`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {can.check_out && (
                                <Button asChild>
                                    <Link href={rentalsRoutes.checkOut(c.id)}>
                                        <KeyRound /> Entregar viatura
                                    </Link>
                                </Button>
                            )}
                            {can.check_in && (
                                <Button asChild>
                                    <Link href={rentalsRoutes.checkIn(c.id)}>
                                        <Undo2 /> Registar devolução
                                    </Link>
                                </Button>
                            )}
                            {can.extend && (
                                <Button
                                    variant="outline"
                                    onClick={() => setDialog('extend')}
                                >
                                    <CalendarPlus /> Prolongar
                                </Button>
                            )}
                            {can.swap && (
                                <Button
                                    variant="outline"
                                    onClick={() => setDialog('swap')}
                                >
                                    <Repeat /> Trocar viatura
                                </Button>
                            )}
                            {c.status !== 'open' &&
                                c.status !== 'cancelled' && (
                                    <Button variant="outline" asChild>
                                        <a
                                            href={rentalsRoutes.print(c.id).url}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <Printer /> Imprimir
                                        </a>
                                    </Button>
                                )}
                            {can.cancel && (
                                <Button
                                    variant="destructive"
                                    onClick={() => setDialog('cancel')}
                                >
                                    <Ban /> Cancelar
                                </Button>
                            )}
                        </div>
                    }
                />

                {topError && (
                    <p className="rounded-xl border border-destructive/40 bg-destructive/10 p-4 text-sm">
                        {topError}
                    </p>
                )}

                {payments &&
                    (payments.account !== null ||
                        c.reservation_id !== null) && (
                        <BalancePanel
                            accounts={
                                payments.account ? [payments.account] : []
                            }
                            href={
                                payments.account
                                    ? paymentsRoutes.accounts.show(
                                          payments.account.id,
                                      ).url
                                    : paymentsRoutes.reservations.show(
                                          c.reservation_id!,
                                      ).url
                            }
                            decimals={decimals}
                            emptyText="Ainda sem movimentos. O pré-pagamento da reserva e a caução passam para aqui na entrega da viatura."
                        />
                    )}

                <div className="grid gap-6 lg:grid-cols-3">
                    <section className="rounded-xl border bg-card p-4 md:p-6">
                        <div className="mb-4 flex items-center justify-between">
                            <h2 className="font-medium">Contrato</h2>
                            <StatusBadge
                                tone={c.late ? 'danger' : statusTone[c.status]}
                            >
                                {c.late ? 'Atrasado' : c.status_label}
                            </StatusBadge>
                        </div>
                        <dl className="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                            <Item label="Cliente" wide>
                                {c.customer ? (
                                    <Link
                                        href={customersRoutes.show(
                                            c.customer.id,
                                        )}
                                        className="underline-offset-4 hover:underline"
                                    >
                                        {c.customer.name}
                                    </Link>
                                ) : (
                                    '-'
                                )}
                            </Item>
                            <Item label="Condutor">{c.driver ?? '-'}</Item>
                            <Item label="Adicionais">
                                {c.additional_drivers.length > 0
                                    ? c.additional_drivers.join(', ')
                                    : '-'}
                            </Item>
                            <Item label="Viatura" wide>
                                {c.vehicle ?? 'Por atribuir'}
                                <div className="text-xs text-muted-foreground">
                                    {c.category}
                                    {c.category !== c.reserved_category &&
                                        ` (reservada: ${c.reserved_category})`}
                                </div>
                            </Item>
                            {c.upgrade_reason && (
                                <Item label="Motivo da troca" wide>
                                    {c.upgrade_reason}
                                </Item>
                            )}
                            <Item label="Entrega">
                                {formatDateTime(c.checked_out_at)}
                                <div className="text-xs text-muted-foreground">
                                    {c.branch}
                                    {c.out_km !== null &&
                                        `, ${formatKm(c.out_km)}, ${fuelLabel(c.out_fuel)}`}
                                </div>
                            </Item>
                            <Item label="Devolução prevista">
                                {formatDateTime(c.expected_return_at)}
                                <div className="text-xs text-muted-foreground">
                                    {c.return_branch}
                                    {c.one_way && ' (outra delegação)'}
                                </div>
                            </Item>
                            {c.checked_in_at && (
                                <Item label="Devolvida" wide>
                                    {formatDateTime(c.checked_in_at)}
                                    <div className="text-xs text-muted-foreground">
                                        {c.actual_return_branch},{' '}
                                        {formatKm(c.in_km)},{' '}
                                        {fuelLabel(c.in_fuel)};{' '}
                                        {formatKm(c.km_driven)} percorridos
                                    </div>
                                    {c.return_time_reason && (
                                        <div className="text-xs text-muted-foreground">
                                            Hora indicada pelo gestor:{' '}
                                            {c.return_time_reason}
                                        </div>
                                    )}
                                </Item>
                            )}
                            {c.reservation_id && (
                                <Item label="Reserva">
                                    <Link
                                        href={reservationsRoutes.show(
                                            c.reservation_id,
                                        )}
                                        className="underline-offset-4 hover:underline"
                                    >
                                        Ver reserva
                                    </Link>
                                </Item>
                            )}
                            {c.deposit_amount !== null && (
                                <Item label="Caução">
                                    {money(c.deposit_amount)}
                                    <div className="text-xs text-muted-foreground">
                                        {[c.deposit_method, c.deposit_reference]
                                            .filter(Boolean)
                                            .join(', ')}
                                    </div>
                                </Item>
                            )}
                            {c.notes && (
                                <Item label="Notas" wide>
                                    <span className="whitespace-pre-line">
                                        {c.notes}
                                    </span>
                                </Item>
                            )}
                            {c.cancel_reason && (
                                <Item label="Motivo do cancelamento" wide>
                                    {c.cancel_reason}
                                </Item>
                            )}
                        </dl>
                    </section>

                    <section className="rounded-xl border bg-card p-4 md:p-6">
                        <h2 className="mb-4 font-medium">
                            {c.settlement ? 'Apuramento' : 'Preço'}
                        </h2>
                        {lines.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                O preço é calculado na entrega.
                            </p>
                        ) : (
                            <>
                                <ul className="grid gap-1 text-sm">
                                    {lines.map((l, i) => (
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
                                <dl className="mt-3 grid gap-1 border-t pt-3 text-sm">
                                    <div className="flex justify-between">
                                        <dt>Imposto</dt>
                                        <dd className="tabular-nums">
                                            {money(
                                                c.settlement?.tax_total ??
                                                    c.quote?.tax_total,
                                            )}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between text-base font-semibold">
                                        <dt>Total</dt>
                                        <dd className="tabular-nums">
                                            {money(
                                                c.settlement?.total ??
                                                    c.quote?.total,
                                            )}
                                        </dd>
                                    </div>
                                    {c.quote && (
                                        <div className="flex justify-between text-muted-foreground">
                                            <dt>Quilometragem</dt>
                                            <dd>
                                                {c.quote.mileage.unlimited
                                                    ? 'Ilimitada'
                                                    : `${c.quote.mileage.included_km} km incluídos`}
                                            </dd>
                                        </div>
                                    )}
                                </dl>
                            </>
                        )}
                        {c.status === 'active' && c.settlement === null && (
                            <p className="mt-3 text-xs text-muted-foreground">
                                Atrasos, quilómetros a mais, combustível e danos
                                são apurados na devolução.
                            </p>
                        )}
                        {adjustments.length > 0 && (
                            <div className="mt-4 border-t pt-3 text-sm">
                                <h3 className="mb-2 font-medium">Ajustes</h3>
                                <ul className="grid gap-1">
                                    {adjustments.map((a, i) => (
                                        <li key={i}>
                                            {a.kind}: {money(a.amount)}
                                            <div className="text-xs text-muted-foreground">
                                                {a.reason}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                        {extensions.length > 0 && (
                            <div className="mt-4 border-t pt-3 text-sm">
                                <h3 className="mb-2 font-medium">
                                    Prolongamentos
                                </h3>
                                <ul className="grid gap-1">
                                    {extensions.map((e, i) => (
                                        <li key={i}>
                                            {formatDateTime(
                                                e.previous_return_at,
                                            )}{' '}
                                            para{' '}
                                            {formatDateTime(e.new_return_at)}
                                            <div className="text-xs text-muted-foreground">
                                                {money(
                                                    e.previous_total,
                                                )} para{' '}
                                                {money(e.new_total)}
                                                {e.kept_previous_price &&
                                                    ' (manteve o preço anterior)'}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                        {swaps.length > 0 && (
                            <div className="mt-4 border-t pt-3 text-sm">
                                <h3 className="mb-2 font-medium">
                                    Trocas de viatura
                                </h3>
                                <ul className="grid gap-1">
                                    {swaps.map((s, i) => (
                                        <li key={i}>
                                            {s.from} para {s.to}
                                            <div className="text-xs text-muted-foreground">
                                                {formatDateTime(
                                                    s.created_at,
                                                )}:{' '}
                                                {s.reason}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </section>

                    <section className="grid content-start gap-6 rounded-xl border bg-card p-4 md:p-6">
                        <div>
                            <h2 className="mb-3 font-medium">Danos</h2>
                            {damages.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Sem danos registados.
                                </p>
                            ) : (
                                <ul className="grid gap-3 text-sm">
                                    {damages.map((d) => (
                                        <li key={d.id}>
                                            <div className="flex items-center justify-between gap-2">
                                                <span>
                                                    {d.zone}: {d.type} (
                                                    {d.severity.toLowerCase()})
                                                </span>
                                                <StatusBadge
                                                    tone={
                                                        d.status === 'pending'
                                                            ? 'warning'
                                                            : 'neutral'
                                                    }
                                                >
                                                    {d.stage === 'out'
                                                        ? 'Na entrega'
                                                        : d.status_label}
                                                </StatusBadge>
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {[
                                                    d.description,
                                                    d.vehicle,
                                                    d.amount !== null
                                                        ? money(d.amount)
                                                        : null,
                                                ]
                                                    .filter(Boolean)
                                                    .join(', ')}
                                            </div>
                                            {can.approve &&
                                                d.stage === 'in' && (
                                                    <Input
                                                        className="mt-2"
                                                        inputMode="decimal"
                                                        aria-label="Valor do dano"
                                                        placeholder={`Valor a cobrar (${currency})`}
                                                        value={
                                                            amounts[d.id] ?? ''
                                                        }
                                                        onChange={(e) =>
                                                            setAmounts((a) => ({
                                                                ...a,
                                                                [d.id]: e.target
                                                                    .value,
                                                            }))
                                                        }
                                                    />
                                                )}
                                            {errors[`damages.${d.id}`] && (
                                                <p className="text-sm text-destructive">
                                                    {errors[`damages.${d.id}`]}
                                                </p>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>

                        {checklist.length > 0 && (
                            <div>
                                <h2 className="mb-3 font-medium">
                                    Lista de verificação
                                </h2>
                                <ul className="grid gap-1 text-sm">
                                    {checklist
                                        .filter((m) => !m.present)
                                        .map((m, i) => (
                                            <li key={i}>
                                                <div className="flex items-center justify-between gap-2">
                                                    <span>
                                                        {m.item}: em falta{' '}
                                                        {m.stage === 'out'
                                                            ? 'na entrega'
                                                            : 'na devolução'}
                                                        {m.amount !== null &&
                                                            ` (${money(m.amount)})`}
                                                    </span>
                                                    {m.status_label && (
                                                        <StatusBadge
                                                            tone={
                                                                m.status ===
                                                                'pending'
                                                                    ? 'warning'
                                                                    : 'neutral'
                                                            }
                                                        >
                                                            {m.status_label}
                                                        </StatusBadge>
                                                    )}
                                                </div>
                                                {can.approve &&
                                                    m.stage === 'in' &&
                                                    m.status !== null && (
                                                        <Input
                                                            className="mt-2"
                                                            inputMode="decimal"
                                                            aria-label={`Valor de ${m.item}`}
                                                            placeholder={`Valor a cobrar (${currency})`}
                                                            value={
                                                                itemAmounts[
                                                                    m.item_id
                                                                ] ?? ''
                                                            }
                                                            onChange={(e) =>
                                                                setItemAmounts(
                                                                    (a) => ({
                                                                        ...a,
                                                                        [m.item_id]:
                                                                            e
                                                                                .target
                                                                                .value,
                                                                    }),
                                                                )
                                                            }
                                                        />
                                                    )}
                                                {errors[
                                                    `checklist.${m.item_id}`
                                                ] && (
                                                    <p className="text-sm text-destructive">
                                                        {
                                                            errors[
                                                                `checklist.${m.item_id}`
                                                            ]
                                                        }
                                                    </p>
                                                )}
                                            </li>
                                        ))}
                                    {checklist.every((m) => m.present) && (
                                        <li className="text-muted-foreground">
                                            Todos os itens presentes.
                                        </li>
                                    )}
                                </ul>
                            </div>
                        )}

                        {can.close && (
                            <div className="grid gap-3 border-t pt-4">
                                <h2 className="font-medium">Ajustes e fecho</h2>
                                {newAdjustments.map((a, i) => (
                                    <div
                                        key={i}
                                        className="grid gap-2 rounded-lg border p-3"
                                    >
                                        <div className="flex gap-2">
                                            <div className="flex-1">
                                                <SimpleSelect
                                                    id={`adjustments.${i}.kind`}
                                                    label="Tipo"
                                                    value={a.kind}
                                                    options={
                                                        options.adjustmentKinds
                                                    }
                                                    onChange={(kind) =>
                                                        setNewAdjustments(
                                                            (all) =>
                                                                all.map(
                                                                    (x, j) =>
                                                                        j === i
                                                                            ? {
                                                                                  ...x,
                                                                                  kind,
                                                                              }
                                                                            : x,
                                                                ),
                                                        )
                                                    }
                                                    error={
                                                        errors[
                                                            `adjustments.${i}.kind`
                                                        ]
                                                    }
                                                />
                                            </div>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                className="self-end"
                                                aria-label="Remover ajuste"
                                                onClick={() =>
                                                    setNewAdjustments((all) =>
                                                        all.filter(
                                                            (_, j) => j !== i,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 />
                                            </Button>
                                        </div>
                                        <Input
                                            inputMode="decimal"
                                            aria-label="Valor do ajuste"
                                            placeholder={`Valor (${currency})`}
                                            value={a.amount}
                                            onChange={(e) =>
                                                setNewAdjustments((all) =>
                                                    all.map((x, j) =>
                                                        j === i
                                                            ? {
                                                                  ...x,
                                                                  amount: e
                                                                      .target
                                                                      .value,
                                                              }
                                                            : x,
                                                    ),
                                                )
                                            }
                                        />
                                        <Input
                                            aria-label="Motivo do ajuste"
                                            placeholder="Motivo"
                                            maxLength={500}
                                            value={a.reason}
                                            onChange={(e) =>
                                                setNewAdjustments((all) =>
                                                    all.map((x, j) =>
                                                        j === i
                                                            ? {
                                                                  ...x,
                                                                  reason: e
                                                                      .target
                                                                      .value,
                                                              }
                                                            : x,
                                                    ),
                                                )
                                            }
                                        />
                                        {(errors[`adjustments.${i}.amount`] ??
                                            errors[
                                                `adjustments.${i}.reason`
                                            ]) && (
                                            <p className="text-sm text-destructive">
                                                {errors[
                                                    `adjustments.${i}.amount`
                                                ] ??
                                                    errors[
                                                        `adjustments.${i}.reason`
                                                    ]}
                                            </p>
                                        )}
                                    </div>
                                ))}
                                <Button
                                    variant="outline"
                                    className="justify-self-start"
                                    onClick={() =>
                                        setNewAdjustments((all) => [
                                            ...all,
                                            {
                                                kind: '',
                                                amount: '',
                                                reason: '',
                                            },
                                        ])
                                    }
                                >
                                    <Plus /> Adicionar ajuste
                                </Button>
                                {!can.approve && (
                                    <p className="text-xs text-muted-foreground">
                                        Reduções até{' '}
                                        {formatPercent(maxAdjustmentBp)} do
                                        total.
                                    </p>
                                )}
                                {pending.length > 0 && !can.approve && (
                                    <p className="text-xs text-muted-foreground">
                                        Há danos ou itens em falta por avaliar:
                                        o gestor tem de definir o valor antes do
                                        fecho.
                                    </p>
                                )}
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        variant="outline"
                                        disabled={processing}
                                        onClick={() =>
                                            post(
                                                RentalActionController.close(
                                                    c.id,
                                                ).url,
                                                {
                                                    damages: amounts,
                                                    checklist: itemAmounts,
                                                    adjustments: newAdjustments,
                                                    close: false,
                                                },
                                                () => {
                                                    setAmounts({});
                                                    setItemAmounts({});
                                                    setNewAdjustments([]);
                                                },
                                            )
                                        }
                                    >
                                        <Save /> Guardar
                                    </Button>
                                    <Button
                                        disabled={processing}
                                        onClick={() =>
                                            post(
                                                RentalActionController.close(
                                                    c.id,
                                                ).url,
                                                {
                                                    damages: amounts,
                                                    checklist: itemAmounts,
                                                    adjustments: newAdjustments,
                                                    close: true,
                                                },
                                                () => {
                                                    setAmounts({});
                                                    setItemAmounts({});
                                                    setNewAdjustments([]);
                                                },
                                            )
                                        }
                                    >
                                        {processing ? (
                                            <Spinner />
                                        ) : (
                                            <CheckCircle2 />
                                        )}{' '}
                                        Fechar contrato
                                    </Button>
                                </div>
                            </div>
                        )}

                        <div className="border-t pt-4">
                            <h2 className="mb-3 font-medium">Histórico</h2>
                            {history.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Sem registos.
                                </p>
                            ) : (
                                <ol className="grid gap-3 text-sm">
                                    {history.map((h) => (
                                        <li key={h.id}>
                                            <div>{h.description}</div>
                                            <div className="text-xs text-muted-foreground">
                                                {formatDateTime(h.created_at)}
                                                {h.causer && `, ${h.causer}`}
                                            </div>
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </div>
                    </section>
                </div>
            </div>

            <Dialog
                open={dialog === 'extend'}
                onOpenChange={(o) => setDialog(o ? 'extend' : null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Prolongar contrato</DialogTitle>
                        <DialogDescription>
                            O preço é recalculado para o período total, com o
                            tarifário em vigor.
                        </DialogDescription>
                    </DialogHeader>
                    <Field
                        label="Nova devolução prevista"
                        name="expected_return_at"
                        error={errors.expected_return_at}
                    >
                        <Input
                            id="expected_return_at"
                            type="datetime-local"
                            value={newReturn}
                            onChange={(e) => setNewReturn(e.target.value)}
                        />
                    </Field>
                    <DialogFooter className="gap-2">
                        <Button
                            variant="outline"
                            onClick={() => setDialog(null)}
                            disabled={processing}
                        >
                            Voltar
                        </Button>
                        <Button
                            disabled={processing}
                            onClick={() =>
                                post(
                                    RentalActionController.extend(c.id).url,
                                    { expected_return_at: newReturn },
                                    () => setDialog(null),
                                )
                            }
                        >
                            {processing && <Spinner />} Prolongar
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog
                open={dialog === 'swap'}
                onOpenChange={(o) => setDialog(o ? 'swap' : null)}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>Trocar viatura</DialogTitle>
                        <DialogDescription>
                            A viatura actual fica na delegação com o estado
                            escolhido; o contrato continua com a nova.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <SimpleSelect
                                id="swap_vehicle_id"
                                label="Nova viatura"
                                value={swap.vehicle_id}
                                options={options.swapVehicles}
                                onChange={(v) =>
                                    setSwap((s) => ({ ...s, vehicle_id: v }))
                                }
                                error={errors.vehicle_id}
                            />
                        </div>
                        <Field
                            label="Km da viatura actual"
                            name="from_km"
                            error={errors.from_km}
                        >
                            <Input
                                id="from_km"
                                type="number"
                                min={c.out_km ?? 0}
                                value={swap.from_km}
                                onChange={(e) =>
                                    setSwap((s) => ({
                                        ...s,
                                        from_km: e.target.value,
                                    }))
                                }
                            />
                        </Field>
                        <SimpleSelect
                            id="from_fuel"
                            label="Combustível da actual"
                            value={swap.from_fuel}
                            options={fuelLevels}
                            onChange={(v) =>
                                setSwap((s) => ({ ...s, from_fuel: v }))
                            }
                            error={errors.from_fuel}
                        />
                        <div className="sm:col-span-2">
                            <SimpleSelect
                                id="from_status_id"
                                label="Estado da viatura actual"
                                value={swap.from_status_id}
                                options={options.returnStatuses}
                                onChange={(v) =>
                                    setSwap((s) => ({
                                        ...s,
                                        from_status_id: v,
                                    }))
                                }
                                error={errors.from_status_id}
                            />
                        </div>
                        {swapStatus?.requires_reason && (
                            <Field
                                label="Motivo do estado"
                                name="status_reason"
                                error={errors.status_reason}
                                className="sm:col-span-2"
                            >
                                <Input
                                    id="status_reason"
                                    maxLength={500}
                                    value={swap.status_reason}
                                    onChange={(e) =>
                                        setSwap((s) => ({
                                            ...s,
                                            status_reason: e.target.value,
                                        }))
                                    }
                                />
                            </Field>
                        )}
                        <Field
                            label="Km da nova viatura"
                            name="to_km"
                            error={errors.to_km}
                        >
                            <Input
                                id="to_km"
                                type="number"
                                min={0}
                                value={swap.to_km}
                                onChange={(e) =>
                                    setSwap((s) => ({
                                        ...s,
                                        to_km: e.target.value,
                                    }))
                                }
                            />
                        </Field>
                        <SimpleSelect
                            id="to_fuel"
                            label="Combustível da nova"
                            value={swap.to_fuel}
                            options={fuelLevels}
                            onChange={(v) =>
                                setSwap((s) => ({ ...s, to_fuel: v }))
                            }
                            error={errors.to_fuel}
                        />
                        <Field
                            label="Motivo da troca"
                            name="swap_reason"
                            error={errors.reason}
                            className="sm:col-span-2"
                        >
                            <Input
                                id="swap_reason"
                                maxLength={500}
                                value={swap.reason}
                                onChange={(e) =>
                                    setSwap((s) => ({
                                        ...s,
                                        reason: e.target.value,
                                    }))
                                }
                            />
                        </Field>
                    </div>
                    <DialogFooter className="gap-2">
                        <Button
                            variant="outline"
                            onClick={() => setDialog(null)}
                            disabled={processing}
                        >
                            Voltar
                        </Button>
                        <Button
                            disabled={processing}
                            onClick={() =>
                                post(
                                    RentalActionController.swap(c.id).url,
                                    swap,
                                    () => setDialog(null),
                                )
                            }
                        >
                            {processing && <Spinner />} Trocar
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog
                open={dialog === 'cancel'}
                onOpenChange={(o) => setDialog(o ? 'cancel' : null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Cancelar contrato</DialogTitle>
                        <DialogDescription>
                            A viatura não chegou a ser entregue. A reserva, se
                            existir, continua confirmada.
                        </DialogDescription>
                    </DialogHeader>
                    <Field label="Motivo" name="reason" error={errors.reason}>
                        <Input
                            id="reason"
                            maxLength={500}
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                        />
                    </Field>
                    <DialogFooter className="gap-2">
                        <Button
                            variant="outline"
                            onClick={() => setDialog(null)}
                            disabled={processing}
                        >
                            Voltar
                        </Button>
                        <Button
                            variant="destructive"
                            disabled={processing}
                            onClick={() =>
                                post(
                                    RentalActionController.cancel(c.id).url,
                                    { reason },
                                    () => setDialog(null),
                                )
                            }
                        >
                            {processing && <Spinner />} Cancelar contrato
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function Item({
    label,
    wide = false,
    children,
}: {
    label: string;
    wide?: boolean;
    children: React.ReactNode;
}) {
    return (
        <div className={wide ? 'col-span-2' : undefined}>
            <dt className="text-muted-foreground">{label}</dt>
            <dd>{children}</dd>
        </div>
    );
}

RentalShow.layout = {
    breadcrumbs: [{ title: 'Contratos', href: rentalsRoutes.index() }],
};

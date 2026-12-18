import { Head, Link, router } from '@inertiajs/react';
import { Ban, CalendarCheck, Car, FileText, Pencil, UserX } from 'lucide-react';
import { useState } from 'react';
import RentalController from '@/actions/App/Modules/Rentals/Http/Controllers/RentalController';
import ReservationActionController from '@/actions/App/Modules/Reservations/Http/Controllers/ReservationActionController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Field } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { BalancePanel } from '@/components/payments/balance-panel';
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
import { formatDateTime, formatMoney, formatPercent } from '@/lib/format';
import customersRoutes from '@/routes/customers';
import reservationsRoutes from '@/routes/reservations';
import type { Option } from '@/types';
import { statusTone } from './types';
import type { Eligibility, Quote, ReservationStatus } from './types';
import type { AccountSummary } from '@/pages/payments/types';
import paymentsRoutes from '@/routes/payments';

type Reservation = {
    id: number;
    number: string;
    status: ReservationStatus;
    status_label: string;
    is_open: boolean;
    pending_expired: boolean;
    branch: string;
    return_branch: string;
    one_way: boolean;
    customer: { id: number; name: string; email: string | null } | null;
    driver: string | null;
    category: string;
    model: string | null;
    vehicle_id: number | null;
    vehicle: string | null;
    pickup_at: string;
    return_at: string;
    blocks_until: string;
    hold_expires_at: string | null;
    manual_discount_bp: number;
    discount_reason: string | null;
    requires_prepayment: boolean;
    notes: string | null;
    currency: string;
    quote: Quote;
    quoted_at: string;
    confirmed_at: string | null;
    cancelled_at: string | null;
    cancel_reason: string | null;
    expired: boolean;
    no_show_at: string | null;
    penalty_amount: number | null;
    penalty_currency: string | null;
    created_by: string;
    created_at: string;
};

type HistoryEntry = {
    id: number;
    event: string | null;
    description: string;
    causer: string | null;
    created_at: string;
    changes: string[];
};

const NONE = '__none__';

export default function ReservationShow({
    reservation: r,
    eligibility,
    cancelPenalty,
    vehicles,
    history,
    payments,
    decimals,
    can,
}: {
    payments: { accounts: AccountSummary[] } | null;
    reservation: Reservation;
    eligibility: Eligibility | null;
    cancelPenalty: { amount: number; currency: string } | null;
    vehicles: Option[];
    history: HistoryEntry[];
    decimals: Record<string, number>;
    can: {
        update: boolean;
        confirm: boolean;
        cancel: boolean;
        no_show: boolean;
        open_rental: boolean;
    };
}) {
    const [processing, setProcessing] = useState(false);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [noShowOpen, setNoShowOpen] = useState(false);
    const [cancelOpen, setCancelOpen] = useState(false);
    const [reason, setReason] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [vehicle, setVehicle] = useState(
        r.vehicle_id ? String(r.vehicle_id) : NONE,
    );

    const money = (v: number | null, currency = r.currency) =>
        formatMoney(v, currency, decimals[currency] ?? 2);
    const options = (close?: () => void) => ({
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onFinish: () => setProcessing(false),
        onSuccess: () => {
            setErrors({});
            close?.();
        },
        onError: (e: Record<string, string>) => {
            setErrors(e);
            close?.();
        },
    });

    const vehicleOptions = r.vehicle_id
        ? [{ value: String(r.vehicle_id), label: r.vehicle ?? '' }, ...vehicles]
        : vehicles;

    return (
        <>
            <Head title={`Reserva ${r.number}`} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={`Reserva ${r.number}`}
                    description={`${r.branch}, criada por ${r.created_by} em ${formatDateTime(r.created_at)}`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {can.open_rental && (
                                <Button
                                    disabled={processing}
                                    onClick={() =>
                                        router.post(
                                            RentalController.fromReservation(
                                                r.id,
                                            ).url,
                                            {},
                                            options(),
                                        )
                                    }
                                >
                                    <FileText /> Abrir contrato
                                </Button>
                            )}
                            {can.confirm && (
                                <Button onClick={() => setConfirmOpen(true)}>
                                    <CalendarCheck /> Confirmar
                                </Button>
                            )}
                            {can.update && (
                                <Button variant="outline" asChild>
                                    <Link href={reservationsRoutes.edit(r.id)}>
                                        <Pencil /> Alterar
                                    </Link>
                                </Button>
                            )}
                            {can.no_show && (
                                <Button
                                    variant="outline"
                                    onClick={() => setNoShowOpen(true)}
                                >
                                    <UserX /> Não compareceu
                                </Button>
                            )}
                            {can.cancel && (
                                <Button
                                    variant="destructive"
                                    onClick={() => setCancelOpen(true)}
                                >
                                    <Ban /> Cancelar
                                </Button>
                            )}
                        </div>
                    }
                />

                {errors.reservation && (
                    <p className="rounded-xl border border-destructive/40 bg-destructive/10 p-4 text-sm">
                        {errors.reservation}
                    </p>
                )}
                {(errors.customer_id ??
                    errors.category_id ??
                    errors.model_id) && (
                    <p className="rounded-xl border border-destructive/40 bg-destructive/10 p-4 text-sm">
                        {errors.customer_id ??
                            errors.category_id ??
                            errors.model_id}
                    </p>
                )}

                {eligibility &&
                    (eligibility.reasons.length > 0 ||
                        eligibility.warnings.length > 0) && (
                        <section
                            className={`rounded-xl border p-4 text-sm ${eligibility.eligible ? 'border-warning/40 bg-warning/10' : 'border-destructive/40 bg-destructive/10'}`}
                        >
                            <p className="mb-1 font-medium">
                                {eligibility.eligible
                                    ? 'Atenção'
                                    : 'O cliente não está elegível para confirmar'}
                            </p>
                            <ul className="list-disc pl-5">
                                {[
                                    ...eligibility.reasons,
                                    ...eligibility.warnings,
                                ].map((x) => (
                                    <li key={x}>{x}</li>
                                ))}
                            </ul>
                        </section>
                    )}

                {payments &&
                    (payments.accounts.length > 0 ||
                        r.status === 'confirmed') && (
                        <BalancePanel
                            accounts={payments.accounts}
                            href={paymentsRoutes.reservations.show(r.id).url}
                            decimals={decimals}
                            emptyText={
                                r.requires_prepayment
                                    ? 'Pré-pagamento em falta.'
                                    : 'Sem pagamentos registados.'
                            }
                        />
                    )}

                <div className="grid gap-6 lg:grid-cols-3">
                    <section className="rounded-xl border bg-card p-4 md:p-6">
                        <div className="mb-4 flex items-center justify-between">
                            <h2 className="font-medium">Reserva</h2>
                            <StatusBadge
                                tone={
                                    r.pending_expired
                                        ? 'neutral'
                                        : statusTone[r.status]
                                }
                            >
                                {r.pending_expired
                                    ? 'Expirada'
                                    : r.status_label}
                            </StatusBadge>
                        </div>
                        <dl className="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                            <Item label="Cliente" wide>
                                {r.customer ? (
                                    <Link
                                        href={customersRoutes.show(
                                            r.customer.id,
                                        )}
                                        className="underline-offset-4 hover:underline"
                                    >
                                        {r.customer.name}
                                    </Link>
                                ) : (
                                    '-'
                                )}
                            </Item>
                            <Item label="Condutor">{r.driver ?? '-'}</Item>
                            <Item label="Email">
                                {r.customer?.email ?? '-'}
                            </Item>
                            <Item label="Levantamento">
                                {formatDateTime(r.pickup_at)}
                                <div className="text-xs text-muted-foreground">
                                    {r.branch}
                                </div>
                            </Item>
                            <Item label="Devolução">
                                {formatDateTime(r.return_at)}
                                <div className="text-xs text-muted-foreground">
                                    {r.return_branch}
                                    {r.one_way && ' (outra delegação)'}
                                </div>
                            </Item>
                            <Item label="Categoria">{r.category}</Item>
                            <Item label="Modelo">{r.model ?? 'Qualquer'}</Item>
                            <Item label="Viatura">
                                {r.vehicle ?? 'Por atribuir'}
                            </Item>
                            <Item label="Ocupa até">
                                {formatDateTime(r.blocks_until)}
                            </Item>
                            {r.hold_expires_at && (
                                <Item label="Pendente até" wide>
                                    {formatDateTime(r.hold_expires_at)}
                                </Item>
                            )}
                            <Item label="Pré-pagamento">
                                {r.requires_prepayment ? 'Exigido' : 'Não'}
                            </Item>
                            {r.notes && (
                                <Item label="Notas" wide>
                                    <span className="whitespace-pre-line">
                                        {r.notes}
                                    </span>
                                </Item>
                            )}
                        </dl>
                    </section>

                    <section className="rounded-xl border bg-card p-4 md:p-6">
                        <h2 className="mb-4 font-medium">Preço</h2>
                        <ul className="grid gap-1 text-sm">
                            {r.quote.lines.map((l, i) => (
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
                                    {money(r.quote.tax_total)}
                                </dd>
                            </div>
                            <div className="flex justify-between text-base font-semibold">
                                <dt>Total</dt>
                                <dd className="tabular-nums">
                                    {money(r.quote.total)}
                                </dd>
                            </div>
                            <div className="flex justify-between text-muted-foreground">
                                <dt>Caução</dt>
                                <dd className="tabular-nums">
                                    {money(r.quote.deposit)}
                                </dd>
                            </div>
                            <div className="flex justify-between text-muted-foreground">
                                <dt>Quilometragem</dt>
                                <dd>
                                    {r.quote.mileage.unlimited
                                        ? 'Ilimitada'
                                        : `${r.quote.mileage.included_km} km incluídos`}
                                </dd>
                            </div>
                        </dl>
                        {r.manual_discount_bp > 0 && (
                            <p className="mt-3 text-xs text-muted-foreground">
                                Desconto manual de{' '}
                                {formatPercent(r.manual_discount_bp)}:{' '}
                                {r.discount_reason}
                            </p>
                        )}
                        <p className="mt-3 text-xs text-muted-foreground">
                            {r.status === 'pending'
                                ? 'Preço indicativo; fica fixo na confirmação.'
                                : `Preço fixado em ${formatDateTime(r.quoted_at)}.`}
                        </p>
                        {r.penalty_amount !== null && (
                            <p className="mt-3 rounded-lg bg-warning/15 px-3 py-2 text-sm">
                                Penalização devida:{' '}
                                {money(
                                    r.penalty_amount,
                                    r.penalty_currency ?? r.currency,
                                )}
                            </p>
                        )}
                        {r.cancel_reason && (
                            <p className="mt-3 text-sm">
                                <span className="text-muted-foreground">
                                    Motivo do cancelamento:{' '}
                                </span>
                                {r.cancel_reason}
                            </p>
                        )}
                    </section>

                    <section className="grid content-start gap-4 rounded-xl border bg-card p-4 md:p-6">
                        {can.update && (
                            <div className="grid gap-2">
                                <h2 className="font-medium">
                                    Atribuir viatura
                                </h2>
                                <Select
                                    value={vehicle}
                                    onValueChange={setVehicle}
                                >
                                    <SelectTrigger aria-label="Viatura">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={NONE}>
                                            Atribuir no levantamento
                                        </SelectItem>
                                        {vehicleOptions.map((v) => (
                                            <SelectItem
                                                key={v.value}
                                                value={v.value}
                                            >
                                                {v.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {errors.vehicle_id && (
                                    <p className="text-sm text-destructive">
                                        {errors.vehicle_id}
                                    </p>
                                )}
                                <Button
                                    variant="outline"
                                    disabled={
                                        processing ||
                                        vehicle ===
                                            (r.vehicle_id
                                                ? String(r.vehicle_id)
                                                : NONE)
                                    }
                                    onClick={() =>
                                        router.put(
                                            ReservationActionController.vehicle(
                                                r.id,
                                            ).url,
                                            {
                                                vehicle_id:
                                                    vehicle === NONE
                                                        ? ''
                                                        : vehicle,
                                            },
                                            options(),
                                        )
                                    }
                                >
                                    <Car /> Guardar viatura
                                </Button>
                            </div>
                        )}

                        <div>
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
                                                {h.changes.length > 0 &&
                                                    ` (${h.changes.join(', ')})`}
                                            </div>
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </div>
                    </section>
                </div>
            </div>

            <ConfirmDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                title="Confirmar reserva"
                description="O preço é recalculado e fica fixo. O cliente recebe a confirmação por email."
                confirmLabel="Confirmar"
                processing={processing}
                onConfirm={() =>
                    router.post(
                        ReservationActionController.confirm(r.id).url,
                        {},
                        options(() => setConfirmOpen(false)),
                    )
                }
            />

            <ConfirmDialog
                open={noShowOpen}
                onOpenChange={setNoShowOpen}
                title="Registar não comparência"
                description="A reserva fica fechada e regista-se a penalização configurada na delegação."
                confirmLabel="Registar"
                destructive
                processing={processing}
                onConfirm={() =>
                    router.post(
                        ReservationActionController.noShow(r.id).url,
                        {},
                        options(() => setNoShowOpen(false)),
                    )
                }
            />

            <Dialog open={cancelOpen} onOpenChange={setCancelOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Cancelar reserva</DialogTitle>
                        <DialogDescription>
                            {cancelPenalty
                                ? `Fora do prazo de cancelamento gratuito: fica registada uma penalização de ${money(cancelPenalty.amount, cancelPenalty.currency)}.`
                                : 'Sem penalização.'}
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
                            onClick={() => setCancelOpen(false)}
                            disabled={processing}
                        >
                            Voltar
                        </Button>
                        <Button
                            variant="destructive"
                            disabled={processing}
                            onClick={() =>
                                router.post(
                                    ReservationActionController.cancel(r.id)
                                        .url,
                                    { reason },
                                    {
                                        ...options(),
                                        onSuccess: () => {
                                            setErrors({});
                                            setCancelOpen(false);
                                        },
                                    },
                                )
                            }
                        >
                            {processing && <Spinner />} Cancelar reserva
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

ReservationShow.layout = {
    breadcrumbs: [{ title: 'Reservas', href: reservationsRoutes.index() }],
};

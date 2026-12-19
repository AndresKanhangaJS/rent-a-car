import { Head, Link, router } from '@inertiajs/react';
import { Ban, FileMinus, Printer } from 'lucide-react';
import { useState } from 'react';
import BillingController from '@/actions/App/Modules/Billing/Http/Controllers/BillingController';
import { Field } from '@/components/form-field';
import InputError from '@/components/input-error';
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
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime, formatMoney, moneyInput } from '@/lib/format';
import billingRoutes from '@/routes/billing';
import type { DocumentRow } from './types';
import { agtTone, rate, typeTone } from './types';

type Doc = DocumentRow & {
    customer_nif: string | null;
    customer_address: string | null;
    net_total: number;
    tax_total: number;
    reason: string | null;
    cancel_reason: string | null;
    cancelled_at: string | null;
    cancelled_by: string | null;
    issued_by: string;
    hash_excerpt: string;
    open: number | null;
};

type Line = {
    id: number;
    description: string;
    quantity: number;
    unit_price: number;
    net: number;
    tax_rate_bp: number;
    tax_amount: number;
    gross: number;
    exemption: string | null;
    available: number;
};

/** Spec Facturação RF-06, RF-07, RF-11: ficha do documento. */
export default function BillingShow({
    document: d,
    lines,
    related,
    can,
}: {
    document: Doc;
    lines: Line[];
    related: (DocumentRow & { visible: boolean })[];
    can: { creditNote: boolean; cancel: boolean };
}) {
    const money = (v: number) => formatMoney(v, d.currency);
    const [dialog, setDialog] = useState<'credit' | 'cancel' | null>(null);
    const [reason, setReason] = useState('');
    const [amounts, setAmounts] = useState<Record<number, string>>({});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const close = () => {
        setDialog(null);
        setErrors({});
    };

    const submit = () => {
        const url =
            dialog === 'credit'
                ? BillingController.creditNote(d.id).url
                : BillingController.cancel(d.id).url;
        router.post(
            url,
            dialog === 'credit' ? { reason, lines: amounts } : { reason },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => {
                    close();
                    setReason('');
                    setAmounts({});
                },
                onError: setErrors,
            },
        );
    };

    return (
        <>
            <Head title={d.document_no} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={d.document_no}
                    description={`${d.type_label} de ${d.customer}`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" asChild>
                                <a
                                    href={BillingController.print(d.id).url}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <Printer /> Imprimir
                                </a>
                            </Button>
                            {can.creditNote && (
                                <Button
                                    variant="outline"
                                    onClick={() => setDialog('credit')}
                                >
                                    <FileMinus /> Nota de crédito
                                </Button>
                            )}
                            {can.cancel && (
                                <Button
                                    variant="outline"
                                    onClick={() => setDialog('cancel')}
                                >
                                    <Ban /> Anular
                                </Button>
                            )}
                        </div>
                    }
                />

                {errors.document && (
                    <p className="text-sm text-destructive">
                        {errors.document}
                    </p>
                )}

                <section className="grid gap-4 rounded-xl border bg-card p-4 md:grid-cols-3 md:p-6">
                    <dl className="grid content-start gap-1 text-sm">
                        <dt className="text-muted-foreground">Estado</dt>
                        <dd className="flex flex-wrap gap-1">
                            <StatusBadge
                                tone={
                                    d.status === 'cancelled'
                                        ? 'neutral'
                                        : typeTone[d.type]
                                }
                            >
                                {d.status_label}
                            </StatusBadge>
                            <StatusBadge tone={agtTone[d.agt_status]}>
                                AGT: {d.agt_label}
                            </StatusBadge>
                        </dd>
                        <dt className="mt-2 text-muted-foreground">Emissão</dt>
                        <dd>
                            {formatDateTime(d.issued_at)} por {d.issued_by}
                        </dd>
                        {d.environment === 'homologation' && (
                            <dd className="text-xs text-muted-foreground">
                                Ambiente de testes, sem validade fiscal.
                            </dd>
                        )}
                    </dl>
                    <dl className="grid content-start gap-1 text-sm">
                        <dt className="text-muted-foreground">Cliente</dt>
                        <dd>{d.customer}</dd>
                        <dd>NIF: {d.customer_nif ?? 'Consumidor final'}</dd>
                        {d.customer_address && <dd>{d.customer_address}</dd>}
                        {d.source_reference && (
                            <>
                                <dt className="mt-2 text-muted-foreground">
                                    Origem
                                </dt>
                                <dd className="font-mono">
                                    {d.source_reference}
                                </dd>
                            </>
                        )}
                    </dl>
                    <dl className="grid content-start gap-1 text-sm">
                        <dt className="text-muted-foreground">Total</dt>
                        <dd className="text-lg font-semibold tabular-nums">
                            {money(d.gross_total)}
                        </dd>
                        <dd className="text-muted-foreground tabular-nums">
                            Sem imposto {money(d.net_total)}, imposto{' '}
                            {money(d.tax_total)}
                        </dd>
                        {d.open !== null && (
                            <dd className="tabular-nums">
                                Por liquidar: {money(d.open)}
                            </dd>
                        )}
                    </dl>
                    {d.reason && (
                        <p className="text-sm md:col-span-3">
                            <span className="text-muted-foreground">
                                Motivo:{' '}
                            </span>
                            {d.reason}
                        </p>
                    )}
                    {d.cancel_reason && (
                        <p className="text-sm md:col-span-3">
                            <span className="text-muted-foreground">
                                Anulado em {formatDateTime(d.cancelled_at)} por{' '}
                                {d.cancelled_by}:{' '}
                            </span>
                            {d.cancel_reason}
                        </p>
                    )}
                </section>

                {lines.length > 0 && (
                    <section className="rounded-xl border bg-card">
                        <h2 className="p-4 font-medium md:px-6">Linhas</h2>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Descrição</TableHead>
                                    <TableHead className="text-right">
                                        Qtd.
                                    </TableHead>
                                    <TableHead className="hidden text-right md:table-cell">
                                        Sem imposto
                                    </TableHead>
                                    <TableHead className="hidden text-right md:table-cell">
                                        Taxa
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Total
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {lines.map((l) => (
                                    <TableRow key={l.id}>
                                        <TableCell className="text-sm">
                                            {l.description}
                                            {l.exemption && (
                                                <div className="text-xs text-muted-foreground">
                                                    Isento: {l.exemption}
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {l.quantity}
                                        </TableCell>
                                        <TableCell className="hidden text-right tabular-nums md:table-cell">
                                            {money(l.net)}
                                        </TableCell>
                                        <TableCell className="hidden text-right md:table-cell">
                                            {rate(l.tax_rate_bp)}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {money(l.gross)}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </section>
                )}

                {related.length > 0 && (
                    <section className="rounded-xl border bg-card">
                        <h2 className="p-4 font-medium md:px-6">
                            Documentos relacionados
                        </h2>
                        <Table>
                            <TableBody>
                                {related.map((r) => (
                                    <TableRow key={r.id}>
                                        <TableCell className="font-mono text-sm">
                                            {r.visible ? (
                                                <Link
                                                    href={billingRoutes.documents.show(
                                                        r.id,
                                                    )}
                                                    className="underline-offset-4 hover:underline"
                                                >
                                                    {r.document_no}
                                                </Link>
                                            ) : (
                                                r.document_no
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                tone={
                                                    r.status === 'cancelled'
                                                        ? 'neutral'
                                                        : typeTone[r.type]
                                                }
                                            >
                                                {r.status === 'cancelled'
                                                    ? `${r.type_label} (anulado)`
                                                    : r.type_label}
                                            </StatusBadge>
                                        </TableCell>
                                        <TableCell className="text-sm">
                                            {formatDateTime(r.issued_at)}
                                        </TableCell>
                                        <TableCell className="text-right text-sm tabular-nums">
                                            {money(r.gross_total)}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </section>
                )}
            </div>

            <Dialog open={dialog !== null} onOpenChange={(o) => !o && close()}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>
                            {dialog === 'credit'
                                ? `Nota de crédito sobre ${d.document_no}`
                                : `Anular ${d.document_no}`}
                        </DialogTitle>
                        <DialogDescription>
                            {dialog === 'credit'
                                ? 'Indique o valor com imposto a creditar em cada linha. O documento original não muda.'
                                : 'Só se anula o que a AGT ainda não recebeu e sem recibos nem notas de crédito válidos.'}
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-4">
                        {dialog === 'credit' && (
                            <div className="grid gap-3">
                                {lines.map((l) => (
                                    <Field
                                        key={l.id}
                                        label={l.description}
                                        name={`lines.${l.id}`}
                                        hint={`Disponível: ${money(l.available)}`}
                                        error={errors[`lines.${l.id}`]}
                                    >
                                        <div className="flex gap-2">
                                            <Input
                                                id={`lines.${l.id}`}
                                                inputMode="decimal"
                                                value={amounts[l.id] ?? ''}
                                                disabled={l.available <= 0}
                                                onChange={(e) =>
                                                    setAmounts({
                                                        ...amounts,
                                                        [l.id]: e.target.value,
                                                    })
                                                }
                                            />
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={l.available <= 0}
                                                onClick={() =>
                                                    setAmounts({
                                                        ...amounts,
                                                        [l.id]: moneyInput(
                                                            l.available,
                                                        ),
                                                    })
                                                }
                                            >
                                                Tudo
                                            </Button>
                                        </div>
                                    </Field>
                                ))}
                                <InputError message={errors.lines} />
                            </div>
                        )}
                        <Field
                            label="Motivo"
                            name="reason"
                            error={errors.reason}
                        >
                            <Textarea
                                id="reason"
                                value={reason}
                                onChange={(e) => setReason(e.target.value)}
                            />
                        </Field>
                        <InputError message={errors.document} />
                    </div>

                    <DialogFooter>
                        <Button variant="outline" onClick={close}>
                            Voltar
                        </Button>
                        <Button onClick={submit} disabled={processing}>
                            {dialog === 'credit'
                                ? 'Emitir nota de crédito'
                                : 'Anular documento'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

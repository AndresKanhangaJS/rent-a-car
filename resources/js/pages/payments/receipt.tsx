import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatMoney } from '@/lib/format';
import type { EntryRow } from './types';

type Entry = EntryRow & {
    branch: string;
    document: string;
    document_kind: string;
    customer: string;
    notes: string | null;
    void_reason: string | null;
    balance: number;
    deposit_held: number;
};

/** RF-09 / RN-10: comprovativo interno de um movimento. Não é documento fiscal (ADR 007). */
export default function PaymentReceipt({
    entry: e,
    decimals,
}: {
    entry: Entry;
    decimals: Record<string, number>;
}) {
    const money = (v: number) =>
        formatMoney(v, e.currency, decimals[e.currency] ?? 2);

    return (
        <>
            <Head title={`Comprovativo ${e.number}`} />

            <div className="mx-auto max-w-2xl bg-white p-8 text-sm text-black print:p-0">
                <div className="mb-6 flex items-start justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-semibold">
                            Comprovativo interno {e.number}
                        </h1>
                        <p>{e.branch}</p>
                    </div>
                    <Button
                        variant="outline"
                        className="print:hidden"
                        onClick={() => window.print()}
                    >
                        <Printer /> Imprimir
                    </Button>
                </div>

                <p className="mb-6 rounded border-2 border-black p-3 text-center font-semibold uppercase">
                    Documento interno. Não serve de recibo nem de factura.
                </p>

                {e.status === 'voided' && (
                    <p className="mb-6 border border-black p-3 text-center font-semibold">
                        ANULADO: {e.void_reason}
                    </p>
                )}

                <dl className="grid grid-cols-[10rem_1fr] gap-x-4 gap-y-2">
                    <dt className="font-medium">Tipo</dt>
                    <dd>{e.type_label}</dd>
                    <dt className="font-medium">Valor</dt>
                    <dd className="text-base font-semibold">
                        {money(e.amount)}
                    </dd>
                    <dt className="font-medium">Forma</dt>
                    <dd>{e.method ?? '-'}</dd>
                    {e.reference && (
                        <>
                            <dt className="font-medium">Referência</dt>
                            <dd>{e.reference}</dd>
                        </>
                    )}
                    <dt className="font-medium">Data</dt>
                    <dd>{formatDateTime(e.received_at)}</dd>
                    <dt className="font-medium">Cliente</dt>
                    <dd>{e.customer}</dd>
                    <dt className="font-medium">{e.document_kind}</dt>
                    <dd>{e.document}</dd>
                    {e.notes && (
                        <>
                            <dt className="font-medium">Observação</dt>
                            <dd>{e.notes}</dd>
                        </>
                    )}
                    <dt className="font-medium">Registado por</dt>
                    <dd>{e.created_by}</dd>
                </dl>

                <div className="mt-6 border-t border-black pt-3">
                    <p>
                        Saldo actual do documento:{' '}
                        {e.balance > 0
                            ? `${money(e.balance)} em dívida`
                            : e.balance < 0
                              ? `${money(-e.balance)} de crédito`
                              : 'liquidado'}
                        .
                    </p>
                    {e.deposit_held > 0 && (
                        <p>Caução disponível: {money(e.deposit_held)}.</p>
                    )}
                </div>

                <div className="mt-16 grid grid-cols-2 gap-8">
                    <div className="border-t border-black pt-1 text-center">
                        Cliente
                    </div>
                    <div className="border-t border-black pt-1 text-center">
                        Funcionário
                    </div>
                </div>
            </div>
        </>
    );
}

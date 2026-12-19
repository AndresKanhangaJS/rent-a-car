import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatMoney } from '@/lib/format';
import type { DocumentRow } from './types';
import { rate } from './types';

type Issuer = {
    nif: string;
    name: string;
    address: string;
    city: string;
    province: string | null;
    country: string;
    vat_regime: string;
    software_name: string;
    software_version: string;
    certificate_number: string | null;
};

type Doc = DocumentRow & {
    issuer: Issuer;
    customer_nif: string | null;
    customer_address: string | null;
    net_total: number;
    tax_total: number;
    reason: string | null;
    cancel_reason: string | null;
    related_no: string | null;
    hash_excerpt: string;
    hash_control: string;
    test: boolean;
};

type Line = {
    description: string;
    quantity: number;
    unit_price: number;
    net: number;
    tax_rate_bp: number;
    tax_amount: number;
    gross: number;
    exemption_code: string | null;
    exemption_reason: string | null;
};

/**
 * Spec Facturação RF-08: representação impressa com código QR e excerto do hash. Menções obrigatórias provisórias
 * até à especificação técnica da AGT (F2).
 */
export default function BillingPrint({
    document: d,
    lines,
    taxes,
    receiptItems,
    copy,
    qr,
}: {
    document: Doc;
    lines: Line[];
    taxes: { rate_bp: number; net: number; tax: number }[];
    receiptItems: {
        document_no: string;
        gross_total: number;
        amount: number;
    }[];
    copy: boolean;
    qr: string;
}) {
    const money = (v: number) => formatMoney(v, d.currency);
    const i = d.issuer;
    const exemptions = lines.filter((l) => l.exemption_code);

    return (
        <>
            <Head title={d.document_no} />

            <div className="mx-auto max-w-3xl bg-white p-8 text-sm text-black print:p-0">
                <div className="mb-6 flex items-start justify-between gap-4">
                    <div>
                        <p className="text-base font-semibold">{i.name}</p>
                        <p>NIF {i.nif}</p>
                        <p>
                            {i.address}, {i.city}
                            {i.province ? `, ${i.province}` : ''}
                        </p>
                        <p>Regime de IVA: {i.vat_regime}</p>
                    </div>
                    <div className="text-right">
                        <h1 className="text-xl font-semibold">
                            {d.type_label} {d.document_no}
                        </h1>
                        <p>{copy ? 'Segunda via' : 'Original'}</p>
                        <p>Data: {formatDateTime(d.issued_at)}</p>
                        <Button
                            variant="outline"
                            className="mt-2 print:hidden"
                            onClick={() => window.print()}
                        >
                            <Printer /> Imprimir
                        </Button>
                    </div>
                </div>

                {d.test && (
                    <p className="mb-4 rounded border-2 border-black p-3 text-center font-semibold uppercase">
                        Documento emitido em ambiente de testes. Sem validade
                        fiscal.
                    </p>
                )}
                {d.status === 'cancelled' && (
                    <p className="mb-4 border border-black p-3 text-center font-semibold">
                        ANULADO: {d.cancel_reason}
                    </p>
                )}

                <div className="mb-6 grid gap-1">
                    <p className="font-medium">Cliente</p>
                    <p>{d.customer}</p>
                    <p>NIF: {d.customer_nif ?? 'Consumidor final'}</p>
                    {d.customer_address && <p>{d.customer_address}</p>}
                    {d.source_reference && (
                        <p>Referência: {d.source_reference}</p>
                    )}
                    {d.related_no && d.type === 'NC' && (
                        <p>Documento de origem: {d.related_no}</p>
                    )}
                    {d.reason && <p>Motivo: {d.reason}</p>}
                </div>

                {lines.length > 0 && (
                    <table className="mb-6 w-full border-collapse">
                        <thead>
                            <tr className="border-b border-black text-left">
                                <th className="py-1">Descrição</th>
                                <th className="py-1 text-right">Qtd.</th>
                                <th className="py-1 text-right">Preço unit.</th>
                                <th className="py-1 text-right">Taxa</th>
                                <th className="py-1 text-right">Valor</th>
                            </tr>
                        </thead>
                        <tbody>
                            {lines.map((l, n) => (
                                <tr
                                    key={n}
                                    className="border-b border-gray-300"
                                >
                                    <td className="py-1">{l.description}</td>
                                    <td className="py-1 text-right">
                                        {l.quantity}
                                    </td>
                                    <td className="py-1 text-right tabular-nums">
                                        {money(l.unit_price)}
                                    </td>
                                    <td className="py-1 text-right">
                                        {rate(l.tax_rate_bp)}
                                        {l.exemption_code &&
                                            ` (${l.exemption_code})`}
                                    </td>
                                    <td className="py-1 text-right tabular-nums">
                                        {money(l.net)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}

                {receiptItems.length > 0 && (
                    <table className="mb-6 w-full border-collapse">
                        <thead>
                            <tr className="border-b border-black text-left">
                                <th className="py-1">Documento liquidado</th>
                                <th className="py-1 text-right">
                                    Total do documento
                                </th>
                                <th className="py-1 text-right">
                                    Valor liquidado
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {receiptItems.map((r) => (
                                <tr
                                    key={r.document_no}
                                    className="border-b border-gray-300"
                                >
                                    <td className="py-1">{r.document_no}</td>
                                    <td className="py-1 text-right tabular-nums">
                                        {money(r.gross_total)}
                                    </td>
                                    <td className="py-1 text-right tabular-nums">
                                        {money(r.amount)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}

                <div className="flex items-start justify-between gap-6">
                    <div
                        className="size-40 shrink-0"
                        // SVG gerado no servidor (BaconQrCode), sem dados do utilizador.
                        dangerouslySetInnerHTML={{ __html: qr }}
                    />
                    <div className="grid min-w-64 gap-1">
                        {taxes.map((t) => (
                            <p
                                key={t.rate_bp}
                                className="flex justify-between gap-4"
                            >
                                <span>
                                    Imposto {rate(t.rate_bp)} sobre{' '}
                                    {money(t.net)}
                                </span>
                                <span className="tabular-nums">
                                    {money(t.tax)}
                                </span>
                            </p>
                        ))}
                        <p className="flex justify-between gap-4">
                            <span>Total sem imposto</span>
                            <span className="tabular-nums">
                                {money(d.net_total)}
                            </span>
                        </p>
                        <p className="flex justify-between gap-4">
                            <span>Total de imposto</span>
                            <span className="tabular-nums">
                                {money(d.tax_total)}
                            </span>
                        </p>
                        <p className="flex justify-between gap-4 border-t border-black pt-1 text-base font-semibold">
                            <span>Total</span>
                            <span className="tabular-nums">
                                {money(d.gross_total)}
                            </span>
                        </p>
                    </div>
                </div>

                {exemptions.length > 0 && (
                    <div className="mt-4">
                        {exemptions.map((l, n) => (
                            <p key={n}>
                                {l.exemption_code}: {l.exemption_reason}
                            </p>
                        ))}
                    </div>
                )}

                <p className="mt-6 border-t border-black pt-2 text-xs">
                    {d.hash_excerpt}-Processado por programa{' '}
                    {i.certificate_number
                        ? `validado n.º ${i.certificate_number}/AGT`
                        : 'em certificação pela AGT'}
                    . {i.software_name} {i.software_version}. Chave{' '}
                    {d.hash_control}.
                </p>
            </div>
        </>
    );
}

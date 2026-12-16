import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { fuelLabel } from '@/components/rentals/fields';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatKm, formatMoney } from '@/lib/format';
import type { SettlementLine } from './types';

type Contract = {
    number: string;
    status_label: string;
    branch: string;
    return_branch: string;
    customer: string;
    driver: string;
    additional_drivers: string[];
    vehicle: string;
    checked_out_at: string | null;
    expected_return_at: string;
    checked_in_at: string | null;
    out_km: number | null;
    out_fuel: number | null;
    in_km: number | null;
    in_fuel: number | null;
    currency: string | null;
    lines: SettlementLine[];
    tax_total: number;
    total: number;
    deposit_amount: number | null;
    deposit_method: string | null;
    mileage: { unlimited: boolean; included_km: number | null } | null;
};

/** RF-12: contrato para impressão e assinatura (C13). */
export default function RentalPrint({
    contract: c,
    terms,
    decimals,
}: {
    contract: Contract;
    terms: string | null;
    decimals: Record<string, number>;
}) {
    const currency = c.currency ?? 'AOA';
    const money = (v: number | null) =>
        formatMoney(v, currency, decimals[currency] ?? 2);

    return (
        <>
            <Head title={`Contrato ${c.number}`} />

            <div className="mx-auto max-w-3xl bg-white p-8 text-sm text-black print:p-0">
                <div className="mb-6 flex items-start justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-semibold">
                            Contrato de aluguer {c.number}
                        </h1>
                        <p>
                            {c.branch}. Estado: {c.status_label}.
                        </p>
                    </div>
                    <Button
                        className="print:hidden"
                        onClick={() => window.print()}
                    >
                        <Printer /> Imprimir
                    </Button>
                </div>

                <table className="mb-6 w-full border-collapse">
                    <tbody>
                        <Row label="Cliente">{c.customer}</Row>
                        <Row label="Condutor">
                            {c.driver}
                            {c.additional_drivers.length > 0 &&
                                `; adicionais: ${c.additional_drivers.join(', ')}`}
                        </Row>
                        <Row label="Viatura">{c.vehicle}</Row>
                        <Row label="Entrega">
                            {formatDateTime(c.checked_out_at)},{' '}
                            {formatKm(c.out_km)}, combustível{' '}
                            {fuelLabel(c.out_fuel)}
                        </Row>
                        <Row label="Devolução prevista">
                            {formatDateTime(c.expected_return_at)},{' '}
                            {c.return_branch}
                        </Row>
                        {c.checked_in_at && (
                            <Row label="Devolução">
                                {formatDateTime(c.checked_in_at)},{' '}
                                {formatKm(c.in_km)}, combustível{' '}
                                {fuelLabel(c.in_fuel)}
                            </Row>
                        )}
                        {c.mileage && (
                            <Row label="Quilometragem">
                                {c.mileage.unlimited
                                    ? 'Ilimitada'
                                    : `${c.mileage.included_km} km incluídos`}
                            </Row>
                        )}
                        {c.deposit_amount !== null && (
                            <Row label="Caução">
                                {money(c.deposit_amount)}
                                {c.deposit_method && ` (${c.deposit_method})`}
                            </Row>
                        )}
                    </tbody>
                </table>

                <table className="mb-6 w-full border-collapse">
                    <thead>
                        <tr className="border-b border-black">
                            <th className="py-1 text-left">Descrição</th>
                            <th className="py-1 text-right">Valor</th>
                        </tr>
                    </thead>
                    <tbody>
                        {c.lines.map((l, i) => (
                            <tr key={i} className="border-b border-gray-300">
                                <td className="py-1">{l.description}</td>
                                <td className="py-1 text-right tabular-nums">
                                    {money(l.gross)}
                                </td>
                            </tr>
                        ))}
                        <tr>
                            <td className="py-1">Imposto</td>
                            <td className="py-1 text-right tabular-nums">
                                {money(c.tax_total)}
                            </td>
                        </tr>
                        <tr className="font-semibold">
                            <td className="py-1">Total</td>
                            <td className="py-1 text-right tabular-nums">
                                {money(c.total)}
                            </td>
                        </tr>
                    </tbody>
                </table>

                <p className="mb-6 text-xs">
                    Este documento não é uma factura.
                </p>

                {terms && (
                    <section className="mb-8">
                        <h2 className="mb-2 font-semibold">Condições gerais</h2>
                        <div className="text-xs whitespace-pre-line">
                            {terms}
                        </div>
                    </section>
                )}

                <div className="grid grid-cols-2 gap-12 pt-12">
                    <div className="border-t border-black pt-1 text-center">
                        O cliente
                    </div>
                    <div className="border-t border-black pt-1 text-center">
                        Pela empresa
                    </div>
                </div>
            </div>
        </>
    );
}

function Row({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <tr className="border-b border-gray-300">
            <th className="w-44 py-1 pr-4 text-left align-top font-medium">
                {label}
            </th>
            <td className="py-1">{children}</td>
        </tr>
    );
}

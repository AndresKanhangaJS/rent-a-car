import type { Tone } from '@/components/status-badge';
import { formatMoney } from '@/lib/format';

export type EntryRow = {
    id: number;
    number: string;
    type:
        | 'payment'
        | 'refund'
        | 'deposit_in'
        | 'deposit_out'
        | 'deposit_applied';
    type_label: string;
    status: 'valid' | 'voided';
    status_label: string;
    method: string | null;
    amount: number;
    sign: number;
    currency: string;
    reference: string | null;
    received_at: string;
    created_by: string;
};

export type AccountSummary = {
    id: number;
    kind: 'contract' | 'reservation' | 'penalty';
    kind_label: string;
    number: string;
    contract_id: number | null;
    reservation_id: number | null;
    currency: string;
    amount: number;
    final: boolean;
    paid: number;
    applied: number;
    deposit_held: number;
    balance: number;
    credit: number;
    applicable: number;
};

export const entryTone: Record<EntryRow['type'], Tone> = {
    payment: 'success',
    refund: 'warning',
    deposit_in: 'info',
    deposit_out: 'neutral',
    deposit_applied: 'info',
};

/** Valor com sinal de caixa: entra (+), sai (-), caução utilizada sem sinal. */
export function signedMoney(
    e: Pick<EntryRow, 'amount' | 'sign' | 'currency'>,
    decimals: Record<string, number>,
): string {
    const value = formatMoney(e.amount, e.currency, decimals[e.currency] ?? 2);

    return e.sign < 0 ? `- ${value}` : value;
}

/** Saldo de uma conta em texto: em dívida, crédito ou liquidado. */
export function balanceText(
    a: Pick<AccountSummary, 'balance' | 'currency'>,
    decimals: Record<string, number>,
): { label: string; value: string; tone: Tone } {
    const d = decimals[a.currency] ?? 2;
    if (a.balance > 0) {
        return {
            label: 'Em dívida',
            value: formatMoney(a.balance, a.currency, d),
            tone: 'danger',
        };
    }
    if (a.balance < 0) {
        return {
            label: 'Crédito do cliente',
            value: formatMoney(-a.balance, a.currency, d),
            tone: 'info',
        };
    }

    return {
        label: 'Liquidado',
        value: formatMoney(0, a.currency, d),
        tone: 'success',
    };
}

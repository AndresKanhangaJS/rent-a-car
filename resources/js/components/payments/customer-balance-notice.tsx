import { formatMoney } from '@/lib/format';

export type CustomerBalance = {
    currency: string;
    debt: number;
    credit: number;
};

/** Pagamentos Y10 / CA-09: dívida e crédito do cliente em todas as delegações (só totais). Não bloqueia. */
export function CustomerBalanceNotice({
    balance,
    decimals,
}: {
    balance: CustomerBalance[];
    decimals: Record<string, number>;
}) {
    const debts = balance.filter((b) => b.debt > 0);
    const credits = balance.filter((b) => b.credit > 0);
    if (debts.length === 0 && credits.length === 0) {
        return null;
    }

    const list = (rows: CustomerBalance[], key: 'debt' | 'credit') =>
        rows
            .map((b) =>
                formatMoney(b[key], b.currency, decimals[b.currency] ?? 2),
            )
            .join(' e ');

    return (
        <section
            className={
                debts.length > 0
                    ? 'rounded-xl border border-amber-500/40 bg-amber-500/10 p-4 text-sm'
                    : 'rounded-xl border bg-card p-4 text-sm'
            }
        >
            {debts.length > 0 && (
                <p>
                    <span className="font-medium">Valores em dívida:</span>{' '}
                    {list(debts, 'debt')}, somando todas as delegações.
                </p>
            )}
            {credits.length > 0 && (
                <p>
                    <span className="font-medium">Crédito do cliente:</span>{' '}
                    {list(credits, 'credit')}.
                </p>
            )}
        </section>
    );
}

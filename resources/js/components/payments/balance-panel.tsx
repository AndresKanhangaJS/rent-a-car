import { Link } from '@inertiajs/react';
import { Wallet } from 'lucide-react';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/format';
import type { AccountSummary } from '@/pages/payments/types';
import { balanceText } from '@/pages/payments/types';

/** Resumo da conta de um documento (contrato ou reserva), com ligação à página de pagamentos. */
export function BalancePanel({
    accounts,
    href,
    decimals,
    emptyText,
}: {
    accounts: AccountSummary[];
    href: string;
    decimals: Record<string, number>;
    emptyText: string;
}) {
    return (
        <section className="rounded-xl border bg-card p-4 md:p-6">
            <div className="mb-4 flex items-center justify-between gap-2">
                <h2 className="font-medium">Pagamentos</h2>
                <Button variant="outline" size="sm" asChild>
                    <Link href={href}>
                        <Wallet /> Abrir
                    </Link>
                </Button>
            </div>
            {accounts.length === 0 ? (
                <p className="text-sm text-muted-foreground">{emptyText}</p>
            ) : (
                <div className="grid gap-4">
                    {accounts.map((a) => {
                        const d = decimals[a.currency] ?? 2;
                        const balance = balanceText(a, decimals);

                        return (
                            <dl
                                key={a.id}
                                className="grid grid-cols-2 gap-x-4 gap-y-2 text-sm"
                            >
                                <dt className="text-muted-foreground">
                                    {a.kind === 'contract' && !a.final
                                        ? 'Valor previsto'
                                        : 'Valor devido'}
                                </dt>
                                <dd className="text-right tabular-nums">
                                    {formatMoney(a.amount, a.currency, d)}
                                </dd>
                                <dt className="text-muted-foreground">Pago</dt>
                                <dd className="text-right tabular-nums">
                                    {formatMoney(a.paid, a.currency, d)}
                                </dd>
                                {a.kind === 'contract' && (
                                    <>
                                        <dt className="text-muted-foreground">
                                            Caução disponível
                                        </dt>
                                        <dd className="text-right tabular-nums">
                                            {formatMoney(
                                                a.deposit_held,
                                                a.currency,
                                                d,
                                            )}
                                        </dd>
                                    </>
                                )}
                                <dt className="text-muted-foreground">Saldo</dt>
                                <dd className="flex items-center justify-end gap-2 tabular-nums">
                                    <StatusBadge tone={balance.tone}>
                                        {balance.label}
                                    </StatusBadge>
                                    {balance.value}
                                </dd>
                            </dl>
                        );
                    })}
                </div>
            )}
        </section>
    );
}

import { Head, Link } from '@inertiajs/react';
import { Car } from 'lucide-react';
import { StatusBadge } from '@/components/status-badge';
import type { Tone } from '@/components/status-badge';
import { dashboard } from '@/routes';
import vehiclesRoutes from '@/routes/fleet/vehicles';

type FleetSummary = {
    total: number;
    by_status: { code: string; name: string; colour: Tone; count: number }[];
};

export default function Dashboard({
    fleet,
    branchName,
}: {
    fleet: FleetSummary | null;
    branchName: string | null;
}) {
    return (
        <>
            <Head title="Painel" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">
                        Painel
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {branchName ?? 'Todas as delegações'}
                    </p>
                </div>

                {fleet && (
                    <section className="rounded-xl border bg-card p-4 md:p-6">
                        <div className="mb-4 flex items-center justify-between gap-2">
                            <h2 className="flex items-center gap-2 font-medium">
                                <Car className="size-4" aria-hidden /> Frota
                            </h2>
                            <Link
                                href={vehiclesRoutes.index()}
                                className="text-sm text-primary underline-offset-4 hover:underline"
                            >
                                Ver viaturas
                            </Link>
                        </div>
                        <p className="mb-4 text-3xl font-semibold tabular-nums">
                            {fleet.total}
                            <span className="ml-2 text-sm font-normal text-muted-foreground">
                                viatura(s)
                            </span>
                        </p>
                        {fleet.by_status.length > 0 && (
                            <ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                {fleet.by_status.map((s) => (
                                    <li
                                        key={s.code}
                                        className="flex items-center justify-between rounded-lg border p-3"
                                    >
                                        <StatusBadge tone={s.colour}>
                                            {s.name}
                                        </StatusBadge>
                                        <span className="font-medium tabular-nums">
                                            {s.count}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                )}
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Painel', href: dashboard() }],
};

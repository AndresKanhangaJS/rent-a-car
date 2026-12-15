import { Head, router } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import { BranchPicker } from '@/components/pricing/fields';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import reservationsRoutes from '@/routes/reservations';
import type { Option } from '@/types';

type Day = { date: string; fleet: number; booked: number; free: number };

const dayLabel = new Intl.DateTimeFormat('pt-AO', {
    weekday: 'short',
    day: '2-digit',
    month: '2-digit',
    timeZone: 'UTC',
});

export default function Availability({
    filters,
    branches,
    rows,
}: {
    filters: { branch: string; from: string };
    branches: Option[];
    rows: { category: string; days: Day[] }[];
}) {
    const dates = rows[0]?.days.map((d) => d.date) ?? [];
    const go = (from: string) =>
        router.get(
            reservationsRoutes.availability().url,
            { branch: filters.branch, from },
            { preserveScroll: true },
        );

    return (
        <>
            <Head title="Disponibilidade" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Disponibilidade"
                    description="Viaturas livres por categoria e dia. Conta o pico de reservas activas de cada dia, já com a margem entre alugueres."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Input
                                type="date"
                                aria-label="A partir de"
                                className="w-full sm:w-44"
                                value={filters.from}
                                onChange={(e) =>
                                    e.target.value && go(e.target.value)
                                }
                            />
                            <BranchPicker
                                url={reservationsRoutes.availability().url}
                                value={filters.branch}
                                branches={branches}
                            />
                        </div>
                    }
                />

                <div className="overflow-x-auto rounded-xl border bg-card">
                    {rows.length === 0 ? (
                        <p className="p-6 text-sm text-muted-foreground">
                            Não há categorias activas.
                        </p>
                    ) : (
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b">
                                    <th className="sticky left-0 bg-card px-3 py-2 text-left font-medium">
                                        Categoria
                                    </th>
                                    {dates.map((d) => (
                                        <th
                                            key={d}
                                            className="px-2 py-2 text-center text-xs font-medium whitespace-nowrap text-muted-foreground"
                                        >
                                            {dayLabel.format(
                                                new Date(`${d}T12:00:00Z`),
                                            )}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row) => (
                                    <tr
                                        key={row.category}
                                        className="border-b last:border-0"
                                    >
                                        <th className="sticky left-0 bg-card px-3 py-2 text-left font-normal whitespace-nowrap">
                                            {row.category}
                                        </th>
                                        {row.days.map((d) => (
                                            <td
                                                key={d.date}
                                                className="px-1 py-1 text-center"
                                                title={`${d.booked} reservadas de ${d.fleet} disponíveis`}
                                            >
                                                <span
                                                    className={cn(
                                                        'inline-block min-w-10 rounded-md px-2 py-1 tabular-nums',
                                                        d.fleet === 0
                                                            ? 'text-muted-foreground'
                                                            : d.free === 0
                                                              ? 'bg-destructive/10 text-destructive'
                                                              : d.free /
                                                                      d.fleet <=
                                                                  0.25
                                                                ? 'bg-warning/15'
                                                                : 'bg-success/12 text-success',
                                                    )}
                                                >
                                                    {d.free}/{d.fleet}
                                                </span>
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </div>
            </div>
        </>
    );
}

Availability.layout = {
    breadcrumbs: [
        { title: 'Reservas', href: reservationsRoutes.index() },
        { title: 'Disponibilidade', href: reservationsRoutes.availability() },
    ],
};

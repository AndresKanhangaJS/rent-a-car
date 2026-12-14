import { Head } from '@inertiajs/react';
import { ChevronDown, ScrollText } from 'lucide-react';
import { Fragment, useState } from 'react';
import { EmptyState } from '@/components/data-table/empty-state';
import { FilterSelect } from '@/components/data-table/filter-select';
import { Pagination } from '@/components/data-table/pagination';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useListFilters } from '@/hooks/use-list-filters';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import auditRoutes from '@/routes/admin/audit';
import type { ListFilters, Option, Paginated } from '@/types';

type Entry = {
    id: number;
    log: string | null;
    event: string | null;
    description: string;
    subject: string | null;
    causer: { id: number; name: string; email: string } | null;
    changes: {
        old: Record<string, unknown> | null;
        new: Record<string, unknown> | null;
    };
    context: Record<string, unknown> | null;
    ip_address: string | null;
    user_agent: string | null;
    created_at: string;
};

type Filters = ListFilters & {
    causer: number | null;
    log: string;
    event: string;
    from: string;
    to: string;
};

const logOptions: Option[] = [
    { value: 'administration', label: 'Administração' },
    { value: 'security', label: 'Segurança' },
];

const eventOptions: Option[] = [
    { value: 'created', label: 'Criação' },
    { value: 'updated', label: 'Alteração' },
    { value: 'access-changed', label: 'Papel/delegações' },
    { value: 'login', label: 'Login' },
    { value: 'login-failed', label: 'Login falhado' },
    { value: 'lockout', label: 'Bloqueio' },
    { value: 'logout', label: 'Logout' },
    { value: 'password-reset', label: 'Password definida' },
    { value: 'password-changed', label: 'Password alterada' },
    { value: 'mfa-enabled', label: 'MFA activado' },
    { value: 'mfa-disabled', label: 'MFA desactivado' },
];

export default function AuditIndex({
    entries,
    filters: initialFilters,
    causers,
}: {
    entries: Paginated<Entry>;
    filters: Filters;
    causers: { id: number; name: string }[];
}) {
    const { filters, update, isLoading } = useListFilters(
        auditRoutes.index().url,
        initialFilters,
    );
    const [expanded, setExpanded] = useState<number | null>(null);

    return (
        <>
            <Head title="Auditoria" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Auditoria"
                    description="Registo imutável de alterações e eventos de segurança. Horas apresentadas em hora de Luanda."
                />

                <div className="rounded-xl border bg-card">
                    <div className="flex flex-col gap-2 border-b p-3 md:flex-row md:flex-wrap md:items-end">
                        <FilterSelect
                            label="Utilizador"
                            allLabel="Todos os utilizadores"
                            value={filters.causer ? String(filters.causer) : ''}
                            options={causers.map((c) => ({
                                value: String(c.id),
                                label: c.name,
                            }))}
                            onChange={(v) =>
                                update({ causer: v ? Number(v) : null })
                            }
                        />
                        <FilterSelect
                            label="Registo"
                            allLabel="Todos os registos"
                            value={filters.log}
                            options={logOptions}
                            onChange={(log) => update({ log })}
                        />
                        <FilterSelect
                            label="Evento"
                            allLabel="Todos os eventos"
                            value={filters.event}
                            options={eventOptions}
                            onChange={(event) => update({ event })}
                        />
                        <div className="flex gap-2">
                            <div className="grid gap-1">
                                <Label
                                    htmlFor="from"
                                    className="text-xs text-muted-foreground"
                                >
                                    De
                                </Label>
                                <Input
                                    id="from"
                                    type="date"
                                    value={filters.from}
                                    onChange={(e) =>
                                        update({ from: e.target.value })
                                    }
                                    className="w-40"
                                />
                            </div>
                            <div className="grid gap-1">
                                <Label
                                    htmlFor="to"
                                    className="text-xs text-muted-foreground"
                                >
                                    Até
                                </Label>
                                <Input
                                    id="to"
                                    type="date"
                                    value={filters.to}
                                    min={filters.from || undefined}
                                    onChange={(e) =>
                                        update({ to: e.target.value })
                                    }
                                    className="w-40"
                                />
                            </div>
                        </div>
                        {isLoading && (
                            <Spinner
                                className="ml-auto"
                                aria-label="A carregar"
                            />
                        )}
                    </div>

                    {entries.data.length === 0 ? (
                        <EmptyState
                            icon={ScrollText}
                            title="Sem registos"
                            description="Nenhum evento corresponde aos filtros."
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Data</TableHead>
                                    <TableHead>Evento</TableHead>
                                    <TableHead className="hidden md:table-cell">
                                        Utilizador
                                    </TableHead>
                                    <TableHead className="hidden lg:table-cell">
                                        Objecto
                                    </TableHead>
                                    <TableHead className="hidden lg:table-cell">
                                        IP
                                    </TableHead>
                                    <TableHead className="w-10">
                                        <span className="sr-only">Detalhe</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {entries.data.map((entry) => (
                                    <Fragment key={entry.id}>
                                        <TableRow>
                                            <TableCell className="text-sm whitespace-nowrap tabular-nums">
                                                {formatDateTime(
                                                    entry.created_at,
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex items-center gap-2">
                                                    <StatusBadge
                                                        tone={
                                                            entry.event ===
                                                                'login-failed' ||
                                                            entry.event ===
                                                                'lockout'
                                                                ? 'danger'
                                                                : entry.log ===
                                                                    'security'
                                                                  ? 'warning'
                                                                  : 'neutral'
                                                        }
                                                    >
                                                        {entry.log ===
                                                        'security'
                                                            ? 'Segurança'
                                                            : 'Admin.'}
                                                    </StatusBadge>
                                                    <span>
                                                        {entry.description}
                                                    </span>
                                                </div>
                                            </TableCell>
                                            <TableCell className="hidden md:table-cell">
                                                {entry.causer ? (
                                                    entry.causer.name
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        Sistema
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="hidden font-mono text-xs lg:table-cell">
                                                {entry.subject ?? '—'}
                                            </TableCell>
                                            <TableCell className="hidden font-mono text-xs lg:table-cell">
                                                {entry.ip_address ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-expanded={
                                                        expanded === entry.id
                                                    }
                                                    aria-label="Ver detalhe"
                                                    onClick={() =>
                                                        setExpanded(
                                                            expanded ===
                                                                entry.id
                                                                ? null
                                                                : entry.id,
                                                        )
                                                    }
                                                >
                                                    <ChevronDown
                                                        className={cn(
                                                            'transition-transform',
                                                            expanded ===
                                                                entry.id &&
                                                                'rotate-180',
                                                        )}
                                                    />
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                        {expanded === entry.id && (
                                            <TableRow className="bg-muted/30 hover:bg-muted/30">
                                                <TableCell colSpan={6}>
                                                    <EntryDetail
                                                        entry={entry}
                                                    />
                                                </TableCell>
                                            </TableRow>
                                        )}
                                    </Fragment>
                                ))}
                            </TableBody>
                        </Table>
                    )}

                    <Pagination data={entries} />
                </div>
            </div>
        </>
    );
}

function EntryDetail({ entry }: { entry: Entry }) {
    const keys = [
        ...new Set([
            ...Object.keys(entry.changes.old ?? {}),
            ...Object.keys(entry.changes.new ?? {}),
        ]),
    ];

    return (
        <div className="grid gap-4 text-sm">
            {keys.length > 0 && (
                <table className="w-full max-w-2xl text-left">
                    <thead className="text-xs text-muted-foreground">
                        <tr>
                            <th className="py-1 pr-4 font-medium">Campo</th>
                            <th className="py-1 pr-4 font-medium">Antes</th>
                            <th className="py-1 font-medium">Depois</th>
                        </tr>
                    </thead>
                    <tbody className="font-mono text-xs">
                        {keys.map((key) => (
                            <tr key={key} className="border-t">
                                <td className="py-1.5 pr-4">{key}</td>
                                <td className="py-1.5 pr-4 text-muted-foreground">
                                    {display(entry.changes.old?.[key])}
                                </td>
                                <td className="py-1.5">
                                    {display(entry.changes.new?.[key])}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
            <dl className="grid gap-1 text-xs text-muted-foreground md:grid-cols-[auto_1fr] md:gap-x-4">
                {entry.causer && (
                    <>
                        <dt>Utilizador</dt>
                        <dd className="text-foreground">
                            {entry.causer.name} ({entry.causer.email})
                        </dd>
                    </>
                )}
                {entry.context && (
                    <>
                        <dt>Contexto</dt>
                        <dd className="font-mono text-foreground">
                            {JSON.stringify(entry.context)}
                        </dd>
                    </>
                )}
                <dt>IP</dt>
                <dd className="font-mono text-foreground">
                    {entry.ip_address ?? '—'}
                </dd>
                <dt>Agente</dt>
                <dd className="break-all text-foreground">
                    {entry.user_agent ?? '—'}
                </dd>
            </dl>
        </div>
    );
}

function display(value: unknown): string {
    if (value === null || value === undefined) {
        return '—';
    }

    if (
        typeof value === 'string' ||
        typeof value === 'number' ||
        typeof value === 'boolean'
    ) {
        return String(value);
    }

    return JSON.stringify(value);
}

AuditIndex.layout = {
    breadcrumbs: [{ title: 'Auditoria', href: auditRoutes.index() }],
};

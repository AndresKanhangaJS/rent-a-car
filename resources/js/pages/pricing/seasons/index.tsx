import { Form, Head } from '@inertiajs/react';
import { CalendarRange, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import SeasonController from '@/actions/App/Modules/Pricing/Http/Controllers/SeasonController';
import { ActiveCheckbox } from '@/components/active-checkbox';
import { EmptyState } from '@/components/data-table/empty-state';
import { PageHeader } from '@/components/page-header';
import {
    BranchPicker,
    SelectField,
    TextField,
} from '@/components/pricing/fields';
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
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDate, formatPercent, percentInput } from '@/lib/format';
import seasonsRoutes from '@/routes/pricing/seasons';
import type { Option } from '@/types';

type Season = {
    id: number;
    name: string;
    starts_on: string;
    ends_on: string;
    recurs_yearly: boolean;
    priority: number;
    mode: 'percent' | 'own_prices';
    mode_label: string;
    adjustment_bp: number | null;
    is_active: boolean;
};

const dayMonth = (date: string) => `${date.slice(8, 10)}/${date.slice(5, 7)}`;

export default function SeasonsIndex({
    seasons,
    filters,
    branches,
    modes,
    can,
}: {
    seasons: Season[];
    filters: { branch: string };
    branches: Option[];
    modes: Option[];
    can: { manage: boolean };
}) {
    const [editing, setEditing] = useState<Season | 'new' | null>(null);

    return (
        <>
            <Head title="Épocas" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Épocas"
                    description="Ajuste percentual ou preços próprios em datas específicas. Com sobreposição, vale a de maior prioridade."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <BranchPicker
                                url={seasonsRoutes.index().url}
                                value={filters.branch}
                                branches={branches}
                            />
                            {can.manage && (
                                <Button onClick={() => setEditing('new')}>
                                    <Plus /> Nova época
                                </Button>
                            )}
                        </div>
                    }
                />

                <div className="rounded-xl border bg-card">
                    {seasons.length === 0 ? (
                        <EmptyState
                            icon={CalendarRange}
                            title="Sem épocas"
                            description="Ex.: Natal e Ano Novo (+20 %), época baixa (-10 %)."
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Época</TableHead>
                                    <TableHead>Datas</TableHead>
                                    <TableHead className="hidden sm:table-cell">
                                        Ajuste
                                    </TableHead>
                                    <TableHead className="hidden md:table-cell">
                                        Prioridade
                                    </TableHead>
                                    <TableHead>Estado</TableHead>
                                    {can.manage && (
                                        <TableHead className="w-12">
                                            <span className="sr-only">
                                                Acções
                                            </span>
                                        </TableHead>
                                    )}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {seasons.map((s) => (
                                    <TableRow key={s.id}>
                                        <TableCell className="font-medium">
                                            {s.name}
                                        </TableCell>
                                        <TableCell className="text-sm">
                                            {s.recurs_yearly
                                                ? `${dayMonth(s.starts_on)} → ${dayMonth(s.ends_on)} (todos os anos)`
                                                : `${formatDate(s.starts_on)} → ${formatDate(s.ends_on)}`}
                                        </TableCell>
                                        <TableCell className="hidden sm:table-cell">
                                            {s.mode === 'percent'
                                                ? formatPercent(s.adjustment_bp)
                                                : s.mode_label}
                                        </TableCell>
                                        <TableCell className="hidden tabular-nums md:table-cell">
                                            {s.priority}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                tone={
                                                    s.is_active
                                                        ? 'success'
                                                        : 'neutral'
                                                }
                                            >
                                                {s.is_active
                                                    ? 'Activa'
                                                    : 'Inactiva'}
                                            </StatusBadge>
                                        </TableCell>
                                        {can.manage && (
                                            <TableCell>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Editar ${s.name}`}
                                                    onClick={() =>
                                                        setEditing(s)
                                                    }
                                                >
                                                    <Pencil />
                                                </Button>
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </div>
            </div>

            {editing !== null && (
                <SeasonDialog
                    season={editing === 'new' ? null : editing}
                    branchId={filters.branch}
                    modes={modes}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function SeasonDialog({
    season,
    branchId,
    modes,
    onClose,
}: {
    season: Season | null;
    branchId: string;
    modes: Option[];
    onClose: () => void;
}) {
    const [mode, setMode] = useState<string>(season?.mode ?? 'percent');

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {season ? `Editar ${season.name}` : 'Nova época'}
                    </DialogTitle>
                    <DialogDescription>
                        Com «todos os anos», o fim pode ser no ano seguinte
                        (ex.: 20/12 → 05/01).
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...(season
                        ? SeasonController.update.form(season.id)
                        : SeasonController.store.form())}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            {!season && (
                                <input
                                    type="hidden"
                                    name="branch_id"
                                    value={branchId}
                                />
                            )}
                            <div className="grid gap-4 sm:grid-cols-2">
                                <TextField
                                    label="Nome"
                                    name="name"
                                    error={errors.name}
                                    defaultValue={season?.name}
                                    required
                                    maxLength={120}
                                    className="sm:col-span-2"
                                />
                                <TextField
                                    label="Início"
                                    name="starts_on"
                                    type="date"
                                    error={errors.starts_on}
                                    defaultValue={season?.starts_on}
                                    required
                                />
                                <TextField
                                    label="Fim"
                                    name="ends_on"
                                    type="date"
                                    error={errors.ends_on}
                                    defaultValue={season?.ends_on}
                                    required
                                />
                                <SelectField
                                    label="Tipo"
                                    name="mode"
                                    error={errors.mode}
                                    options={modes}
                                    value={mode}
                                    onValueChange={setMode}
                                />
                                {mode === 'percent' ? (
                                    <TextField
                                        label="Ajuste (%)"
                                        name="adjustment"
                                        inputMode="decimal"
                                        error={errors.adjustment_bp}
                                        defaultValue={percentInput(
                                            season?.adjustment_bp,
                                        )}
                                        hint="Ex.: 20 ou -10,5"
                                        required
                                    />
                                ) : (
                                    <p className="self-end text-sm text-muted-foreground">
                                        Defina os preços da época em cada
                                        tarifário.
                                    </p>
                                )}
                                <TextField
                                    label="Prioridade"
                                    name="priority"
                                    type="number"
                                    error={errors.priority}
                                    defaultValue={season?.priority ?? 0}
                                    hint="Maior vence em sobreposição."
                                />
                            </div>
                            <ActiveCheckbox
                                name="recurs_yearly"
                                label="Repete todos os anos"
                                defaultChecked={season?.recurs_yearly ?? false}
                            />
                            <ActiveCheckbox
                                label="Activa"
                                defaultChecked={season?.is_active ?? true}
                            />
                            <DialogFooter>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Guardar
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

SeasonsIndex.layout = {
    breadcrumbs: [{ title: 'Épocas', href: seasonsRoutes.index() }],
};

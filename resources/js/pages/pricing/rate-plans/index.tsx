import { Form, Head, Link } from '@inertiajs/react';
import { Plus, Settings2, Tags } from 'lucide-react';
import { useState } from 'react';
import RatePlanController from '@/actions/App/Modules/Pricing/Http/Controllers/RatePlanController';
import SettingsController from '@/actions/App/Modules/Pricing/Http/Controllers/SettingsController';
import { ActiveCheckbox } from '@/components/active-checkbox';
import { EmptyState } from '@/components/data-table/empty-state';
import { ListToolbar } from '@/components/data-table/list-toolbar';
import { Pagination } from '@/components/data-table/pagination';
import { ImportDialog } from '@/components/import-dialog';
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
import { useListFilters } from '@/hooks/use-list-filters';
import { formatDate } from '@/lib/format';
import ratePlansRoutes from '@/routes/pricing/rate-plans';
import type { ListFilters, Option, Paginated } from '@/types';
import type { RatePlan } from '../types';

type Options = { currencies: Option[]; taxCodes: Option[] };

export default function RatePlansIndex({
    plans,
    filters: initialFilters,
    branches,
    settings,
    options,
    can,
}: {
    plans: Paginated<RatePlan>;
    filters: ListFilters & { branch: string };
    branches: Option[];
    settings: { grace_minutes: number };
    options: Options;
    can: { manage: boolean; import: boolean };
}) {
    const { filters, update, isLoading } = useListFilters(
        ratePlansRoutes.index().url,
        initialFilters,
    );
    const [creating, setCreating] = useState(false);
    const [settingsOpen, setSettingsOpen] = useState(false);

    return (
        <>
            <Head title="Tarifários" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Tarifários"
                    description="Preços por categoria, modelo ou viatura. Só um preço activo por alvo e época."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <BranchPicker
                                url={ratePlansRoutes.index().url}
                                value={filters.branch}
                                branches={branches}
                            />
                            {can.manage && (
                                <Button
                                    variant="outline"
                                    onClick={() => setSettingsOpen(true)}
                                >
                                    <Settings2 /> Tolerância (
                                    {settings.grace_minutes} min)
                                </Button>
                            )}
                            {can.import && (
                                <ImportDialog
                                    type="pricing.rate-plan-items"
                                    label="Preços de tarifários"
                                />
                            )}
                            {can.manage && (
                                <Button onClick={() => setCreating(true)}>
                                    <Plus /> Novo tarifário
                                </Button>
                            )}
                        </div>
                    }
                />

                <div className="rounded-xl border bg-card">
                    <ListToolbar
                        search={filters.search}
                        onSearch={(search) => update({ search }, true)}
                        placeholder="Pesquisar por código ou nome"
                        isLoading={isLoading}
                    />
                    {plans.data.length === 0 ? (
                        <EmptyState
                            icon={Tags}
                            title="Sem tarifários"
                            description="Crie um tarifário ou copie-o de outra delegação."
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Tarifário</TableHead>
                                    <TableHead className="hidden md:table-cell">
                                        Vigência
                                    </TableHead>
                                    <TableHead className="hidden sm:table-cell">
                                        Preços
                                    </TableHead>
                                    <TableHead className="hidden lg:table-cell">
                                        Moeda / imposto
                                    </TableHead>
                                    <TableHead>Estado</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {plans.data.map((p) => (
                                    <TableRow key={p.id}>
                                        <TableCell>
                                            <Link
                                                href={ratePlansRoutes.show(
                                                    p.id,
                                                )}
                                                className="font-medium underline-offset-4 hover:underline"
                                            >
                                                {p.name}
                                            </Link>
                                            <div className="font-mono text-xs text-muted-foreground">
                                                {p.code}
                                            </div>
                                        </TableCell>
                                        <TableCell className="hidden text-sm md:table-cell">
                                            {formatDate(p.valid_from)} →{' '}
                                            {p.valid_to
                                                ? formatDate(p.valid_to)
                                                : 'sem fim'}
                                        </TableCell>
                                        <TableCell className="hidden tabular-nums sm:table-cell">
                                            {p.items_count}
                                        </TableCell>
                                        <TableCell className="hidden text-sm lg:table-cell">
                                            {p.currency}, {p.tax_code}{' '}
                                            {p.prices_include_tax
                                                ? 'incluído'
                                                : 'acrescido'}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                tone={
                                                    p.is_active
                                                        ? 'success'
                                                        : 'neutral'
                                                }
                                            >
                                                {p.is_active
                                                    ? 'Activo'
                                                    : 'Inactivo'}
                                            </StatusBadge>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                    <Pagination data={plans} />
                </div>
            </div>

            {creating && (
                <RatePlanDialog
                    plan={null}
                    branchId={filters.branch}
                    options={options}
                    onClose={() => setCreating(false)}
                />
            )}

            <Dialog open={settingsOpen} onOpenChange={setSettingsOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Tolerância de atraso</DialogTitle>
                        <DialogDescription>
                            Minutos depois de cada bloco de 24 h sem custo.
                            Acima disso cobram-se horas extra, até ao valor de
                            um dia.
                        </DialogDescription>
                    </DialogHeader>
                    <Form
                        {...SettingsController.update.form()}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setSettingsOpen(false)}
                        className="grid gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="branch_id"
                                    value={filters.branch}
                                />
                                <TextField
                                    label="Tolerância (minutos)"
                                    name="grace_minutes"
                                    type="number"
                                    error={errors.grace_minutes}
                                    defaultValue={settings.grace_minutes}
                                    required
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
        </>
    );
}

export function RatePlanDialog({
    plan,
    branchId,
    options,
    onClose,
}: {
    plan: RatePlan | null;
    branchId?: string;
    options: Options;
    onClose: () => void;
}) {
    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        {plan ? `Editar ${plan.name}` : 'Novo tarifário'}
                    </DialogTitle>
                    <DialogDescription>
                        {plan
                            ? 'Código e moeda não podem ser alterados.'
                            : 'Fica inactivo até o activar. Os valores dos preços ficam na moeda escolhida.'}
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...(plan
                        ? RatePlanController.update.form(plan.id)
                        : RatePlanController.store.form())}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            {!plan && (
                                <input
                                    type="hidden"
                                    name="branch_id"
                                    value={branchId}
                                />
                            )}
                            {errors.branch_id && (
                                <p className="text-sm text-destructive">
                                    {errors.branch_id}
                                </p>
                            )}
                            <div className="grid gap-4 sm:grid-cols-2">
                                {!plan && (
                                    <TextField
                                        label="Código"
                                        name="code"
                                        error={errors.code}
                                        required
                                        maxLength={20}
                                        mono
                                    />
                                )}
                                <TextField
                                    label="Nome"
                                    name="name"
                                    error={errors.name}
                                    defaultValue={plan?.name}
                                    required
                                    maxLength={120}
                                    className={plan ? 'sm:col-span-2' : ''}
                                />
                                {!plan && (
                                    <SelectField
                                        label="Moeda"
                                        name="currency"
                                        error={errors.currency}
                                        options={options.currencies}
                                        defaultValue="AOA"
                                    />
                                )}
                                <SelectField
                                    label="Imposto"
                                    name="tax_code"
                                    error={errors.tax_code}
                                    options={options.taxCodes}
                                    defaultValue={
                                        plan?.tax_code ??
                                        options.taxCodes[0]?.value
                                    }
                                    hint={
                                        options.taxCodes.length === 0
                                            ? 'A sede tem de criar as taxas de imposto.'
                                            : undefined
                                    }
                                />
                                <TextField
                                    label="Início da vigência"
                                    name="valid_from"
                                    type="date"
                                    error={errors.valid_from}
                                    defaultValue={plan?.valid_from}
                                    required
                                />
                                <TextField
                                    label="Fim da vigência"
                                    name="valid_to"
                                    type="date"
                                    error={errors.valid_to}
                                    defaultValue={plan?.valid_to}
                                    optional
                                />
                                <TextField
                                    label="Duração mínima (h)"
                                    name="min_hours"
                                    type="number"
                                    error={errors.min_hours}
                                    defaultValue={plan?.min_hours}
                                    optional
                                />
                                <TextField
                                    label="Duração máxima (h)"
                                    name="max_hours"
                                    type="number"
                                    error={errors.max_hours}
                                    defaultValue={plan?.max_hours}
                                    optional
                                />
                                <TextField
                                    label="Observações"
                                    name="notes"
                                    error={errors.notes}
                                    defaultValue={plan?.notes}
                                    optional
                                    maxLength={1000}
                                    className="sm:col-span-2"
                                />
                            </div>
                            <ActiveCheckbox
                                name="prices_include_tax"
                                label="Os preços incluem imposto"
                                defaultChecked={
                                    plan?.prices_include_tax ?? true
                                }
                            />
                            <ActiveCheckbox
                                defaultChecked={plan?.is_active ?? false}
                                hint="Só um preço activo por alvo e época. Tarifários exclusivos de acordos corporativos podem ficar inactivos."
                            />
                            {errors.is_active && (
                                <p className="text-sm text-destructive">
                                    {errors.is_active}
                                </p>
                            )}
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

RatePlansIndex.layout = {
    breadcrumbs: [{ title: 'Tarifários', href: ratePlansRoutes.index() }],
};

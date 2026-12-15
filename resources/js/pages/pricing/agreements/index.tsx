import { Form, Head } from '@inertiajs/react';
import { Handshake, Pencil, Plus } from 'lucide-react';
import { useEffect, useState } from 'react';
import AgreementController from '@/actions/App/Modules/Pricing/Http/Controllers/AgreementController';
import { ActiveCheckbox } from '@/components/active-checkbox';
import { EmptyState } from '@/components/data-table/empty-state';
import { ListToolbar } from '@/components/data-table/list-toolbar';
import { Pagination } from '@/components/data-table/pagination';
import { Field } from '@/components/form-field';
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
import { Input } from '@/components/ui/input';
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
import {
    formatDate,
    formatMoney,
    formatPercent,
    moneyInput,
    percentInput,
} from '@/lib/format';
import agreementsRoutes from '@/routes/pricing/agreements';
import type { ListFilters, Option, Paginated } from '@/types';

type Agreement = {
    id: number;
    code: string;
    customer_id: number;
    customer: string;
    valid_from: string;
    valid_to: string | null;
    mode: 'discount' | 'rate_plan';
    mode_label: string;
    currency: string;
    discount_bp: number | null;
    discount_includes_extras: boolean;
    rate_plan_id: number | null;
    rate_plan: string | null;
    deposit_amount: number | null;
    km_included_per_day: number | null;
    unlimited_km: boolean;
    is_active: boolean;
    notes: string | null;
};

type CurrencyOption = Option & { decimals: number };
type Options = {
    modes: Option[];
    ratePlans: (Option & { currency: string })[];
    currencies: CurrencyOption[];
};

export default function AgreementsIndex({
    agreements,
    filters: initialFilters,
    branches,
    options,
    can,
}: {
    agreements: Paginated<Agreement>;
    filters: ListFilters & { branch: string };
    branches: Option[];
    options: Options;
    can: { manage: boolean };
}) {
    const [editing, setEditing] = useState<Agreement | 'new' | null>(null);
    const { filters, update, isLoading } = useListFilters(
        agreementsRoutes.index().url,
        initialFilters,
    );

    return (
        <>
            <Head title="Acordos corporativos" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Acordos corporativos"
                    description="Condições negociadas com empresas: desconto ou tarifário próprio, caução e quilometragem."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <BranchPicker
                                url={agreementsRoutes.index().url}
                                value={filters.branch}
                                branches={branches}
                            />
                            {can.manage && (
                                <Button onClick={() => setEditing('new')}>
                                    <Plus /> Novo acordo
                                </Button>
                            )}
                        </div>
                    }
                />

                <div className="rounded-xl border bg-card">
                    <ListToolbar
                        search={filters.search}
                        onSearch={(search) => update({ search }, true)}
                        placeholder="Pesquisar por código ou empresa"
                        isLoading={isLoading}
                    />
                    {agreements.data.length === 0 ? (
                        <EmptyState
                            icon={Handshake}
                            title="Sem acordos"
                            description="Crie um acordo para uma empresa cliente desta delegação."
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Empresa</TableHead>
                                    <TableHead>Condição</TableHead>
                                    <TableHead className="hidden md:table-cell">
                                        Vigência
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
                                {agreements.data.map((a) => (
                                    <TableRow key={a.id}>
                                        <TableCell>
                                            <div className="font-medium">
                                                {a.customer}
                                            </div>
                                            <div className="font-mono text-xs text-muted-foreground">
                                                {a.code}
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-sm">
                                            {a.mode === 'discount'
                                                ? `Desconto de ${formatPercent(a.discount_bp)}${a.discount_includes_extras ? ', incluindo extras' : ''}`
                                                : a.rate_plan}
                                            {a.deposit_amount !== null && (
                                                <div className="text-xs text-muted-foreground">
                                                    Caução de{' '}
                                                    {formatMoney(
                                                        a.deposit_amount,
                                                        a.currency,
                                                        decimalsOf(
                                                            options.currencies,
                                                            a.currency,
                                                        ),
                                                    )}
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell className="hidden text-sm md:table-cell">
                                            {formatDate(a.valid_from)} →{' '}
                                            {a.valid_to
                                                ? formatDate(a.valid_to)
                                                : 'sem fim'}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                tone={
                                                    a.is_active
                                                        ? 'success'
                                                        : 'neutral'
                                                }
                                            >
                                                {a.is_active
                                                    ? 'Activo'
                                                    : 'Inactivo'}
                                            </StatusBadge>
                                        </TableCell>
                                        {can.manage && (
                                            <TableCell>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Editar ${a.code}`}
                                                    onClick={() =>
                                                        setEditing(a)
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
                    <Pagination data={agreements} />
                </div>
            </div>

            {editing !== null && (
                <AgreementDialog
                    agreement={editing === 'new' ? null : editing}
                    branchId={filters.branch}
                    options={options}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

type Company = { id: number; name: string };

const decimalsOf = (currencies: CurrencyOption[], code: string) =>
    currencies.find((c) => c.value === code)?.decimals ?? 2;

/** Pesquisa de empresas activas da delegação (JSON). */
function CompanyPicker({
    branchId,
    error,
}: {
    branchId: string;
    error?: string;
}) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<Company[]>([]);
    const [selected, setSelected] = useState<Company | null>(null);

    useEffect(() => {
        if (selected || query.trim().length < 2) {
            return;
        }

        const controller = new AbortController();
        const timer = setTimeout(() => {
            fetch(
                AgreementController.companies({
                    query: { branch: branchId, q: query },
                }).url,
                {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                },
            )
                .then((r) => (r.ok ? r.json() : { data: [] }))
                .then((json: { data: Company[] }) => setResults(json.data))
                .catch(() => undefined);
        }, 250);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [query, branchId, selected]);

    return (
        <Field
            label="Empresa"
            name="customer_search"
            error={error}
            className="sm:col-span-2"
        >
            <input
                type="hidden"
                name="customer_id"
                value={selected?.id ?? ''}
            />
            <Input
                id="customer_search"
                autoComplete="off"
                placeholder="Nome ou NIF (mín. 2 caracteres)"
                value={selected ? selected.name : query}
                onChange={(e) => {
                    setSelected(null);
                    setQuery(e.target.value);
                }}
            />
            {!selected && results.length > 0 && query.trim().length >= 2 && (
                <ul className="max-h-48 overflow-y-auto rounded-md border text-sm">
                    {results.map((c) => (
                        <li key={c.id}>
                            <button
                                type="button"
                                className="w-full px-3 py-2 text-left hover:bg-accent"
                                onClick={() => {
                                    setSelected(c);
                                    setResults([]);
                                }}
                            >
                                {c.name}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </Field>
    );
}

function AgreementDialog({
    agreement,
    branchId,
    options,
    onClose,
}: {
    agreement: Agreement | null;
    branchId: string;
    options: Options;
    onClose: () => void;
}) {
    const [mode, setMode] = useState<string>(agreement?.mode ?? 'discount');
    const [currency, setCurrency] = useState<string>(
        agreement?.currency ?? options.currencies[0]?.value ?? 'AOA',
    );
    const decimals = decimalsOf(options.currencies, currency);

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        {agreement
                            ? `Acordo ${agreement.code} com ${agreement.customer}`
                            : 'Novo acordo'}
                    </DialogTitle>
                    <DialogDescription>
                        Aplica-se às cotações desta empresa dentro da vigência.
                        Campos vazios usam o valor do tarifário.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...(agreement
                        ? AgreementController.update.form(agreement.id)
                        : AgreementController.store.form())}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-4 sm:grid-cols-2">
                                {!agreement && (
                                    <>
                                        <input
                                            type="hidden"
                                            name="branch_id"
                                            value={branchId}
                                        />
                                        <CompanyPicker
                                            branchId={branchId}
                                            error={errors.customer_id}
                                        />
                                        <TextField
                                            label="Código"
                                            name="code"
                                            error={errors.code}
                                            required
                                            maxLength={20}
                                            mono
                                        />
                                        <SelectField
                                            label="Moeda"
                                            name="currency"
                                            error={errors.currency}
                                            options={options.currencies}
                                            value={currency}
                                            onValueChange={setCurrency}
                                            hint="Não pode ser alterada depois."
                                        />
                                    </>
                                )}
                                <SelectField
                                    label="Tipo"
                                    name="mode"
                                    error={errors.mode}
                                    options={options.modes}
                                    value={mode}
                                    onValueChange={setMode}
                                />
                                {mode === 'discount' ? (
                                    <TextField
                                        label="Desconto (%)"
                                        name="discount"
                                        inputMode="decimal"
                                        error={errors.discount_bp}
                                        defaultValue={percentInput(
                                            agreement?.discount_bp,
                                        )}
                                        required
                                        hint="Sobre o aluguer e, se marcado abaixo, sobre os extras."
                                    />
                                ) : (
                                    <SelectField
                                        label="Tarifário do acordo"
                                        name="rate_plan_id"
                                        error={errors.rate_plan_id}
                                        options={options.ratePlans.filter(
                                            (p) => p.currency === currency,
                                        )}
                                        defaultValue={
                                            agreement?.rate_plan_id
                                                ? String(agreement.rate_plan_id)
                                                : undefined
                                        }
                                        hint="Pode ficar inactivo para uso geral."
                                    />
                                )}
                                <TextField
                                    label="Início"
                                    name="valid_from"
                                    type="date"
                                    error={errors.valid_from}
                                    defaultValue={agreement?.valid_from}
                                    required
                                />
                                <TextField
                                    label="Fim"
                                    name="valid_to"
                                    type="date"
                                    error={errors.valid_to}
                                    defaultValue={agreement?.valid_to}
                                    optional
                                />
                                <TextField
                                    label={`Caução (${currency})`}
                                    name="deposit_amount"
                                    inputMode="decimal"
                                    error={errors.deposit_amount}
                                    defaultValue={moneyInput(
                                        agreement?.deposit_amount,
                                        decimals,
                                    )}
                                    optional
                                    hint="0 = sem caução; vazio = a do tarifário."
                                />
                                <TextField
                                    label="Km incluídos por dia"
                                    name="km_included_per_day"
                                    type="number"
                                    error={errors.km_included_per_day}
                                    defaultValue={
                                        agreement?.km_included_per_day
                                    }
                                    optional
                                />
                                <TextField
                                    label="Observações"
                                    name="notes"
                                    error={errors.notes}
                                    defaultValue={agreement?.notes}
                                    optional
                                    maxLength={1000}
                                    className="sm:col-span-2"
                                />
                            </div>
                            {mode === 'discount' && (
                                <ActiveCheckbox
                                    name="discount_includes_extras"
                                    label="O desconto também se aplica aos extras"
                                    defaultChecked={
                                        agreement?.discount_includes_extras ??
                                        false
                                    }
                                />
                            )}
                            <ActiveCheckbox
                                name="unlimited_km"
                                label="Quilometragem ilimitada"
                                defaultChecked={
                                    agreement?.unlimited_km ?? false
                                }
                            />
                            <ActiveCheckbox
                                defaultChecked={agreement?.is_active ?? true}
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

AgreementsIndex.layout = {
    breadcrumbs: [
        { title: 'Acordos corporativos', href: agreementsRoutes.index() },
    ],
};

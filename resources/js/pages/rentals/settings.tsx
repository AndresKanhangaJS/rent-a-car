import { Head, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import RentalSettingsController from '@/actions/App/Modules/Rentals/Http/Controllers/RentalSettingsController';
import { Field } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { BranchPicker } from '@/components/pricing/fields';
import { SimpleSelect } from '@/components/rentals/fields';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import rentalsRoutes from '@/routes/rentals';
import type { Option } from '@/types';

type BranchSettings = {
    default_return_status_id: string;
    fuel_currency: string;
    fuel_rates: Record<string, string>;
    fuel_rate_currencies: Record<string, string>;
};

type Catalog = {
    terms_text: string;
    items: {
        id: string;
        name: string;
        is_active: boolean;
        reference_amount: string;
        currency: string;
    }[];
};

const DEFAULT = '__default__';

export default function RentalSettings({
    branchId,
    branches,
    settings,
    categories,
    statuses,
    currencies,
    catalog,
}: {
    branchId: string;
    branches: Option[];
    settings: BranchSettings | null;
    categories: Option[];
    statuses: Option[];
    currencies: Option[];
    catalog: Catalog | null;
}) {
    return (
        <>
            <Head title="Configuração de contratos" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Configuração de contratos"
                    description="Regras da delegação, condições gerais e lista de verificação."
                    actions={
                        settings && (
                            <BranchPicker
                                url={rentalsRoutes.settings.edit().url}
                                value={branchId}
                                branches={branches}
                            />
                        )
                    }
                />

                {settings && (
                    <BranchForm
                        key={branchId}
                        branchId={branchId}
                        settings={settings}
                        categories={categories}
                        statuses={statuses}
                        currencies={currencies}
                    />
                )}
                {catalog && (
                    <CatalogForm catalog={catalog} currencies={currencies} />
                )}
            </div>
        </>
    );
}

function BranchForm({
    branchId,
    settings,
    categories,
    statuses,
    currencies,
}: {
    branchId: string;
    settings: BranchSettings;
    categories: Option[];
    statuses: Option[];
    currencies: Option[];
}) {
    const [status, setStatus] = useState(
        settings.default_return_status_id || DEFAULT,
    );
    const [currency, setCurrency] = useState(settings.fuel_currency);
    const [rates, setRates] = useState(settings.fuel_rates);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    return (
        <section className="grid max-w-3xl gap-4 rounded-xl border bg-card p-4 md:p-6">
            <h2 className="font-medium">Delegação</h2>
            <div className="grid gap-4 sm:grid-cols-2">
                <SimpleSelect
                    id="default_return_status_id"
                    label="Estado da viatura depois da devolução"
                    value={status}
                    options={[
                        { value: DEFAULT, label: 'Em preparação (padrão)' },
                        ...statuses,
                    ]}
                    onChange={setStatus}
                    error={errors.default_return_status_id}
                    hint="Pré-seleccionado no check-in; o balcão pode mudar."
                />
                <SimpleSelect
                    id="fuel_currency"
                    label="Moeda do combustível"
                    value={currency}
                    options={currencies}
                    onChange={setCurrency}
                    error={errors.fuel_currency}
                />
            </div>
            <div className="grid gap-2">
                <h3 className="text-sm font-medium">
                    Valor por ¼ de depósito em falta
                </h3>
                <p className="text-xs text-muted-foreground">
                    Sem valor, o combustível em falta não é cobrado nessa
                    categoria.
                </p>
                {categories.map((c) => {
                    const stored = settings.fuel_rate_currencies[c.value];

                    return (
                        <div
                            key={c.value}
                            className="grid items-center gap-2 sm:grid-cols-[1fr_12rem]"
                        >
                            <label
                                htmlFor={`rate-${c.value}`}
                                className="text-sm"
                            >
                                {c.label}
                            </label>
                            <Input
                                id={`rate-${c.value}`}
                                inputMode="decimal"
                                value={rates[c.value] ?? ''}
                                aria-invalid={!!errors[`fuel_rates.${c.value}`]}
                                onChange={(e) =>
                                    setRates((r) => ({
                                        ...r,
                                        [c.value]: e.target.value,
                                    }))
                                }
                            />
                            {stored &&
                                stored !== currency &&
                                rates[c.value] && (
                                    <p className="rounded-lg bg-warning/15 p-2 text-sm sm:col-span-2">
                                        Este valor foi gravado em {stored}.
                                        Reveja-o: ao guardar passa a valer em{' '}
                                        {currency}.
                                    </p>
                                )}
                            {errors[`fuel_rates.${c.value}`] && (
                                <p className="text-sm text-destructive sm:col-span-2">
                                    {errors[`fuel_rates.${c.value}`]}
                                </p>
                            )}
                        </div>
                    );
                })}
                {errors.fuel_rates && (
                    <p className="text-sm text-destructive">
                        {errors.fuel_rates}
                    </p>
                )}
            </div>
            <div>
                <Button
                    disabled={processing}
                    onClick={() =>
                        router.put(
                            RentalSettingsController.update().url,
                            {
                                branch_id: branchId,
                                default_return_status_id:
                                    status === DEFAULT ? '' : status,
                                fuel_currency: currency,
                                fuel_rates: rates,
                            },
                            {
                                preserveScroll: true,
                                onStart: () => setProcessing(true),
                                onFinish: () => setProcessing(false),
                                onSuccess: () => setErrors({}),
                                onError: setErrors,
                            },
                        )
                    }
                >
                    {processing && <Spinner />} Guardar delegação
                </Button>
            </div>
        </section>
    );
}

function CatalogForm({
    catalog,
    currencies,
}: {
    catalog: Catalog;
    currencies: Option[];
}) {
    const [terms, setTerms] = useState(catalog.terms_text);
    const [items, setItems] = useState(catalog.items);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    return (
        <section className="grid max-w-3xl gap-4 rounded-xl border bg-card p-4 md:p-6">
            <h2 className="font-medium">Todas as delegações</h2>
            <Field
                label="Condições gerais"
                name="terms_text"
                optional
                error={errors.terms_text}
                hint="Impressas no contrato."
            >
                <Textarea
                    id="terms_text"
                    rows={10}
                    maxLength={20000}
                    value={terms}
                    onChange={(e) => setTerms(e.target.value)}
                />
            </Field>
            <div className="grid gap-2">
                <h3 className="text-sm font-medium">Lista de verificação</h3>
                <p className="text-xs text-muted-foreground">
                    Os itens não se apagam: desactive os que já não se usam. O
                    valor de referência é cobrado quando o item falta na
                    devolução; valores acima dele ficam por avaliar pelo gestor.
                </p>
                {items.map((item, i) => (
                    <div key={item.id || `new-${i}`} className="grid gap-1">
                        <div className="flex items-center gap-3">
                            <Input
                                aria-label="Nome do item"
                                maxLength={100}
                                value={item.name}
                                onChange={(e) =>
                                    setItems((all) =>
                                        all.map((x, j) =>
                                            j === i
                                                ? { ...x, name: e.target.value }
                                                : x,
                                        ),
                                    )
                                }
                            />
                            <label className="flex items-center gap-2 text-sm whitespace-nowrap">
                                <Checkbox
                                    checked={item.is_active}
                                    onCheckedChange={(c) =>
                                        setItems((all) =>
                                            all.map((x, j) =>
                                                j === i
                                                    ? {
                                                          ...x,
                                                          is_active: c === true,
                                                      }
                                                    : x,
                                            ),
                                        )
                                    }
                                />
                                Activo
                            </label>
                        </div>
                        <div className="flex items-center gap-3">
                            <Input
                                aria-label={`Valor de referência de ${item.name || 'novo item'}`}
                                inputMode="decimal"
                                placeholder="Valor de referência (opcional)"
                                value={item.reference_amount}
                                onChange={(e) =>
                                    setItems((all) =>
                                        all.map((x, j) =>
                                            j === i
                                                ? {
                                                      ...x,
                                                      reference_amount:
                                                          e.target.value,
                                                  }
                                                : x,
                                        ),
                                    )
                                }
                            />
                            <div className="w-32 shrink-0">
                                <SimpleSelect
                                    id={`item-currency-${i}`}
                                    label="Moeda"
                                    value={item.currency}
                                    options={currencies}
                                    onChange={(v) =>
                                        setItems((all) =>
                                            all.map((x, j) =>
                                                j === i
                                                    ? { ...x, currency: v }
                                                    : x,
                                            ),
                                        )
                                    }
                                />
                            </div>
                        </div>
                        {[
                            errors[`items.${i}.name`],
                            errors[`items.${i}.reference_amount`],
                            errors[`items.${i}.currency`],
                        ]
                            .filter(Boolean)
                            .map((e) => (
                                <p key={e} className="text-sm text-destructive">
                                    {e}
                                </p>
                            ))}
                    </div>
                ))}
                <Button
                    variant="outline"
                    className="justify-self-start"
                    onClick={() =>
                        setItems((all) => [
                            ...all,
                            {
                                id: '',
                                name: '',
                                is_active: true,
                                reference_amount: '',
                                currency: 'AOA',
                            },
                        ])
                    }
                >
                    <Plus /> Adicionar item
                </Button>
            </div>
            <div>
                <Button
                    disabled={processing}
                    onClick={() =>
                        router.put(
                            RentalSettingsController.catalog().url,
                            { terms_text: terms, items },
                            {
                                preserveScroll: true,
                                onStart: () => setProcessing(true),
                                onFinish: () => setProcessing(false),
                                onSuccess: () => setErrors({}),
                                onError: setErrors,
                            },
                        )
                    }
                >
                    {processing && <Spinner />} Guardar condições e lista
                </Button>
            </div>
        </section>
    );
}

RentalSettings.layout = {
    breadcrumbs: [
        { title: 'Contratos', href: rentalsRoutes.index() },
        { title: 'Configuração', href: rentalsRoutes.settings.edit() },
    ],
};

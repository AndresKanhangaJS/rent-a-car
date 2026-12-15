import { Head } from '@inertiajs/react';
import { Calculator } from 'lucide-react';
import { useState } from 'react';
import QuoteController from '@/actions/App/Modules/Pricing/Http/Controllers/QuoteController';
import { Field } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { BranchPicker, SelectField } from '@/components/pricing/fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatMoney, formatPercent } from '@/lib/format';
import quoteRoutes from '@/routes/pricing/quote';
import type { Option } from '@/types';

type ExtraOption = {
    id: number;
    name: string;
    currency: string;
    max_quantity: number;
    charge_unit_label: string;
};

type QuoteLine = {
    type: 'rental' | 'extra' | 'discount';
    description: string;
    amount: number;
    net: number;
    tax: number;
    gross: number;
    tax_rate_bp: number;
};

type Quote = {
    currency: string;
    rate_plan: { code: string; name: string; prices_include_tax: boolean };
    agreement: { code: string } | null;
    duration: {
        full_days: number;
        extra_hours: number;
        total_hours: number;
        chargeable_days: number;
    };
    lines: QuoteLine[];
    subtotal: number;
    tax_total: number;
    total: number;
    deposit: number;
    mileage: {
        unlimited: boolean;
        included_km: number | null;
        extra_km_amount: number;
    };
};

const csrf = () =>
    decodeURIComponent(
        document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
    );

export default function QuoteSimulator({
    filters,
    branches,
    vehicles,
    categories,
    extras,
    decimals,
}: {
    filters: { branch: string };
    branches: Option[];
    vehicles: Option[];
    categories: Option[];
    extras: ExtraOption[];
    decimals: Record<string, number>;
}) {
    const [by, setBy] = useState<'category' | 'vehicle'>('category');
    const [target, setTarget] = useState('');
    const [pickup, setPickup] = useState('');
    const [dropoff, setDropoff] = useState('');
    const [quantities, setQuantities] = useState<Record<number, number>>({});
    const [result, setResult] = useState<Quote | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [loading, setLoading] = useState(false);

    const submit = async (e: React.FormEvent) => {
        e.preventDefault();
        setLoading(true);
        setErrors({});

        try {
            const response = await fetch(QuoteController.store().url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({
                    branch_id: filters.branch,
                    [by === 'vehicle' ? 'vehicle_id' : 'category_id']: target,
                    pickup_at: pickup,
                    return_at: dropoff,
                    extras: quantities,
                }),
            });
            const json = await response.json();

            if (response.ok) {
                setResult(json as Quote);
            } else {
                setResult(null);
                const errs = (json.errors ?? {}) as Record<string, string[]>;
                setErrors(
                    Object.fromEntries(
                        Object.entries(errs).map(([k, v]) => [k, v[0]]),
                    ),
                );
            }
        } finally {
            setLoading(false);
        }
    };

    const money = (v: number) =>
        result
            ? formatMoney(v, result.currency, decimals[result.currency] ?? 2)
            : '';
    const firstError = errors.quote ?? errors.extras ?? errors.customer_id;

    return (
        <>
            <Head title="Simulador de cotação" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Simulador de cotação"
                    description="Calcula o preço com as regras em vigor: escalão pela duração total, tolerância, épocas dia a dia, extras e imposto."
                    actions={
                        <BranchPicker
                            url={quoteRoutes.show().url}
                            value={filters.branch}
                            branches={branches}
                        />
                    }
                />

                <div className="grid gap-6 lg:grid-cols-[minmax(0,26rem)_1fr]">
                    <form
                        onSubmit={submit}
                        className="grid content-start gap-4 rounded-xl border bg-card p-4 md:p-6"
                    >
                        <SelectField
                            label="Cotar por"
                            name="by"
                            options={[
                                { value: 'category', label: 'Categoria' },
                                { value: 'vehicle', label: 'Viatura' },
                            ]}
                            value={by}
                            onValueChange={(v) => {
                                setBy(v as 'category' | 'vehicle');
                                setTarget('');
                            }}
                        />
                        <SelectField
                            key={by}
                            label={by === 'vehicle' ? 'Viatura' : 'Categoria'}
                            name="target"
                            error={errors.vehicle_id ?? errors.category_id}
                            options={by === 'vehicle' ? vehicles : categories}
                            value={target}
                            onValueChange={setTarget}
                        />
                        <Field
                            label="Levantamento"
                            name="pickup_at"
                            error={errors.pickup_at}
                        >
                            <Input
                                id="pickup_at"
                                type="datetime-local"
                                required
                                value={pickup}
                                onChange={(e) => setPickup(e.target.value)}
                            />
                        </Field>
                        <Field
                            label="Devolução"
                            name="return_at"
                            error={errors.return_at}
                        >
                            <Input
                                id="return_at"
                                type="datetime-local"
                                required
                                value={dropoff}
                                onChange={(e) => setDropoff(e.target.value)}
                            />
                        </Field>
                        {extras.length > 0 && (
                            <fieldset className="grid gap-2">
                                <legend className="mb-1 text-sm font-medium">
                                    Extras
                                </legend>
                                {extras.map((x) => (
                                    <label
                                        key={x.id}
                                        className="flex items-center justify-between gap-3 text-sm"
                                    >
                                        <span>
                                            {x.name}{' '}
                                            <span className="text-muted-foreground">
                                                (
                                                {x.charge_unit_label.toLowerCase()}
                                                )
                                            </span>
                                        </span>
                                        <Input
                                            type="number"
                                            min={0}
                                            max={x.max_quantity}
                                            className="w-20"
                                            aria-label={`Quantidade de ${x.name}`}
                                            value={quantities[x.id] ?? 0}
                                            onChange={(e) =>
                                                setQuantities({
                                                    ...quantities,
                                                    [x.id]: Number(
                                                        e.target.value,
                                                    ),
                                                })
                                            }
                                        />
                                    </label>
                                ))}
                            </fieldset>
                        )}
                        <Button type="submit" disabled={loading || !target}>
                            {loading ? <Spinner /> : <Calculator />}
                            Calcular
                        </Button>
                    </form>

                    <section className="rounded-xl border bg-card p-4 md:p-6">
                        {firstError && (
                            <p className="mb-4 rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-sm">
                                {firstError}
                            </p>
                        )}
                        {!result ? (
                            <p className="text-sm text-muted-foreground">
                                Preencha os dados e calcule para ver o detalhe
                                do preço.
                            </p>
                        ) : (
                            <div className="grid gap-4">
                                <div className="text-sm text-muted-foreground">
                                    Tarifário {result.rate_plan.code}, com{' '}
                                    {result.duration.chargeable_days}{' '}
                                    {result.duration.chargeable_days === 1
                                        ? 'dia cobrado'
                                        : 'dias cobrados'}
                                    {result.duration.extra_hours > 0 &&
                                        ` (inclui ${result.duration.extra_hours} h extra)`}
                                    {result.agreement &&
                                        `. Acordo ${result.agreement.code} aplicado`}
                                    .
                                </div>
                                <table className="w-full text-sm">
                                    <thead className="text-left text-xs text-muted-foreground">
                                        <tr>
                                            <th className="pb-2 font-medium">
                                                Descrição
                                            </th>
                                            <th className="hidden pb-2 text-right font-medium sm:table-cell">
                                                Imposto
                                            </th>
                                            <th className="pb-2 text-right font-medium">
                                                Valor
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {result.lines.map((l, i) => (
                                            <tr key={i}>
                                                <td className="py-2">
                                                    {l.description}
                                                </td>
                                                <td className="hidden py-2 text-right text-muted-foreground tabular-nums sm:table-cell">
                                                    {formatPercent(
                                                        l.tax_rate_bp,
                                                    )}
                                                </td>
                                                <td className="py-2 text-right tabular-nums">
                                                    {money(l.gross)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                                <dl className="grid grid-cols-2 gap-y-1 border-t pt-3 text-sm">
                                    <dt className="text-muted-foreground">
                                        Sem imposto
                                    </dt>
                                    <dd className="text-right tabular-nums">
                                        {money(result.subtotal)}
                                    </dd>
                                    <dt className="text-muted-foreground">
                                        Imposto
                                    </dt>
                                    <dd className="text-right tabular-nums">
                                        {money(result.tax_total)}
                                    </dd>
                                    <dt className="font-medium">Total</dt>
                                    <dd className="text-right text-lg font-semibold tabular-nums">
                                        {money(result.total)}
                                    </dd>
                                </dl>
                                <dl className="grid grid-cols-2 gap-y-1 rounded-lg bg-muted/50 p-3 text-sm">
                                    <dt className="text-muted-foreground">
                                        Caução
                                    </dt>
                                    <dd className="text-right tabular-nums">
                                        {money(result.deposit)}
                                    </dd>
                                    <dt className="text-muted-foreground">
                                        Quilometragem
                                    </dt>
                                    <dd className="text-right">
                                        {result.mileage.unlimited
                                            ? 'Ilimitada'
                                            : `${result.mileage.included_km} km incluídos, depois ${money(result.mileage.extra_km_amount)} por km`}
                                    </dd>
                                </dl>
                            </div>
                        )}
                    </section>
                </div>
            </div>
        </>
    );
}

QuoteSimulator.layout = {
    breadcrumbs: [{ title: 'Simulador de cotação', href: quoteRoutes.show() }],
};

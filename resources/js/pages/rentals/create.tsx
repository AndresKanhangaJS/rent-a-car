import { Head, router } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useState } from 'react';
import RentalController from '@/actions/App/Modules/Rentals/Http/Controllers/RentalController';
import { CustomerSearch } from '@/components/customer-search';
import { Field } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { BranchPicker } from '@/components/pricing/fields';
import { SimpleSelect } from '@/components/rentals/fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import rentalsRoutes from '@/routes/rentals';
import type { Option } from '@/types';

type ExtraOption = {
    id: number;
    name: string;
    currency: string;
    max_quantity: number;
    charge_unit_label: string;
};

export default function RentalCreate({
    branchId,
    branches,
    returnBranches,
    vehicles,
    extras,
}: {
    branchId: string;
    branches: Option[];
    returnBranches: Option[];
    vehicles: Option[];
    extras: ExtraOption[];
}) {
    const [customer, setCustomer] = useState<{
        id: number;
        name: string;
    } | null>(null);
    const [data, setData] = useState({
        vehicle_id: '',
        return_branch_id: branchId,
        expected_return_at: '',
        notes: '',
    });
    const [quantities, setQuantities] = useState<Record<string, string>>({});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const set = (key: keyof typeof data, value: string) =>
        setData((d) => ({ ...d, [key]: value }));

    const submit = () =>
        router.post(
            RentalController.store().url,
            {
                branch_id: branchId,
                customer_id: customer?.id ?? '',
                ...data,
                extras: quantities,
            },
            {
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: setErrors,
            },
        );

    return (
        <>
            <Head title="Contrato sem reserva" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Contrato sem reserva"
                    description="Cliente ao balcão: escolha a viatura disponível e a devolução prevista. O preço calcula-se na entrega."
                    actions={
                        <BranchPicker
                            url={rentalsRoutes.create().url}
                            value={branchId}
                            branches={branches}
                        />
                    }
                />

                {(errors.contract ?? errors.branch_id) && (
                    <p className="rounded-xl border border-destructive/40 bg-destructive/10 p-4 text-sm">
                        {errors.contract ?? errors.branch_id}
                    </p>
                )}

                <div className="grid max-w-3xl gap-6">
                    <section className="grid gap-4 rounded-xl border bg-card p-4 md:p-6">
                        <h2 className="font-medium">Cliente</h2>
                        <CustomerSearch
                            branchId={branchId}
                            selected={customer}
                            error={errors.customer_id}
                            onSelect={(id, hit) =>
                                setCustomer(
                                    id && hit ? { id, name: hit.name } : null,
                                )
                            }
                        />
                    </section>

                    <section className="grid gap-4 rounded-xl border bg-card p-4 sm:grid-cols-2 md:p-6">
                        <h2 className="font-medium sm:col-span-2">Aluguer</h2>
                        <div className="sm:col-span-2">
                            <SimpleSelect
                                id="vehicle_id"
                                label="Viatura"
                                value={data.vehicle_id}
                                options={vehicles}
                                onChange={(v) => set('vehicle_id', v)}
                                error={errors.vehicle_id}
                                placeholder={
                                    vehicles.length === 0
                                        ? 'Sem viaturas disponíveis'
                                        : 'Escolher viatura'
                                }
                            />
                        </div>
                        <Field
                            label="Devolução prevista"
                            name="expected_return_at"
                            error={errors.expected_return_at}
                        >
                            <Input
                                id="expected_return_at"
                                type="datetime-local"
                                value={data.expected_return_at}
                                onChange={(e) =>
                                    set('expected_return_at', e.target.value)
                                }
                            />
                        </Field>
                        <SimpleSelect
                            id="return_branch_id"
                            label="Delegação de devolução"
                            value={data.return_branch_id}
                            options={returnBranches}
                            onChange={(v) => set('return_branch_id', v)}
                            error={errors.return_branch_id}
                        />
                    </section>

                    {extras.length > 0 && (
                        <section className="grid gap-3 rounded-xl border bg-card p-4 md:p-6">
                            <h2 className="font-medium">Extras</h2>
                            {extras.map((x) => (
                                <div
                                    key={x.id}
                                    className="flex items-center justify-between gap-3 text-sm"
                                >
                                    <span>
                                        {x.name}
                                        <span className="ml-2 text-xs text-muted-foreground">
                                            {x.charge_unit_label}
                                        </span>
                                    </span>
                                    <Input
                                        type="number"
                                        min={0}
                                        max={x.max_quantity}
                                        className="w-20"
                                        aria-label={`Quantidade de ${x.name}`}
                                        value={quantities[x.id] ?? ''}
                                        onChange={(e) =>
                                            setQuantities((q) => ({
                                                ...q,
                                                [x.id]: e.target.value,
                                            }))
                                        }
                                    />
                                </div>
                            ))}
                            {errors.extras && (
                                <p className="text-sm text-destructive">
                                    {errors.extras}
                                </p>
                            )}
                        </section>
                    )}

                    <section className="grid gap-4 rounded-xl border bg-card p-4 md:p-6">
                        <Field
                            label="Notas"
                            name="notes"
                            optional
                            error={errors.notes}
                        >
                            <Textarea
                                id="notes"
                                maxLength={2000}
                                value={data.notes}
                                onChange={(e) => set('notes', e.target.value)}
                            />
                        </Field>
                    </section>

                    <div>
                        <Button onClick={submit} disabled={processing}>
                            {processing ? <Spinner /> : <FileText />} Abrir
                            contrato
                        </Button>
                    </div>
                </div>
            </div>
        </>
    );
}

RentalCreate.layout = {
    breadcrumbs: [
        { title: 'Contratos', href: rentalsRoutes.index() },
        { title: 'Sem reserva', href: rentalsRoutes.create() },
    ],
};

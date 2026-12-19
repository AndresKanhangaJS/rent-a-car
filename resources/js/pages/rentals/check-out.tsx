import { Head, router } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import { useMemo, useState } from 'react';
import RentalActionController from '@/actions/App/Modules/Rentals/Http/Controllers/RentalActionController';
import { Field } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { CustomerBalanceNotice } from '@/components/payments/customer-balance-notice';
import type { CustomerBalance } from '@/components/payments/customer-balance-notice';
import {
    ChecklistEditor,
    DamagesEditor,
    fuelLevels,
    initialChecklist,
    payloadChecklist,
    SimpleSelect,
} from '@/components/rentals/fields';
import type { DamageInput } from '@/components/rentals/fields';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatMoney } from '@/lib/format';
import rentalsRoutes from '@/routes/rentals';
import type { Option } from '@/types';
import type { Eligibility, Quote } from '../reservations/types';
import type { DamageOptions } from './types';

type VehicleOption = Option & {
    category_id: string;
    model_id: string;
    odometer_km: number;
};

type Contract = {
    id: number;
    number: string;
    reservation_id: number | null;
    walk_in: boolean;
    customer: { id: number; name: string } | null;
    driver_id: string;
    vehicle_id: string;
    reserved_category_id: string;
    reserved_category: string;
    reserved_model_id: string;
    reserved_model: string | null;
    expected_return_local: string;
    currency: string | null;
    deposit_amount: number | null;
    quote: Quote | null;
};

export default function RentalCheckOut({
    contract: c,
    drivers,
    eligibility,
    vehicles,
    checklist,
    damageOptions,
    depositMethods,
    customerBalance,
    decimals,
}: {
    customerBalance: CustomerBalance[] | null;
    contract: Contract;
    drivers: Option[];
    eligibility: Eligibility | null;
    vehicles: VehicleOption[];
    checklist: Option[];
    damageOptions: DamageOptions;
    depositMethods: Option[];
    decimals: Record<string, number>;
}) {
    const initialVehicle = vehicles.find((v) => v.value === c.vehicle_id);
    const [data, setData] = useState({
        vehicle_id: initialVehicle ? c.vehicle_id : '',
        driver_id: c.driver_id || (drivers[0]?.value ?? ''),
        out_km: initialVehicle ? String(initialVehicle.odometer_km) : '',
        out_fuel: '4',
        deposit_method: '',
        deposit_reference: '',
        upgrade_reason: '',
        expected_return_at: c.expected_return_local,
    });
    const [additional, setAdditional] = useState<string[]>([]);
    const [damages, setDamages] = useState<DamageInput[]>([]);
    const [marks, setMarks] = useState(() => initialChecklist(checklist));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const set = (key: keyof typeof data, value: string) =>
        setData((d) => ({ ...d, [key]: value }));

    const vehicle = vehicles.find((v) => v.value === data.vehicle_id);
    const upgrade = useMemo(
        () =>
            vehicle !== undefined &&
            (vehicle.category_id !== c.reserved_category_id ||
                (c.reserved_model_id !== '' &&
                    vehicle.model_id !== c.reserved_model_id)),
        [vehicle, c.reserved_category_id, c.reserved_model_id],
    );
    const sorted = useMemo(
        () =>
            [...vehicles].sort(
                (a, b) =>
                    Number(b.category_id === c.reserved_category_id) -
                    Number(a.category_id === c.reserved_category_id),
            ),
        [vehicles, c.reserved_category_id],
    );
    const money = (v: number | null) =>
        c.currency
            ? formatMoney(v, c.currency, decimals[c.currency] ?? 2)
            : '-';

    const submit = () =>
        router.post(
            RentalActionController.checkOut(c.id).url,
            {
                ...data,
                expected_return_at: c.walk_in ? data.expected_return_at : '',
                additional_drivers: additional,
                damages,
                checklist: payloadChecklist(marks, false),
            },
            {
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: setErrors,
            },
        );

    const firstError =
        errors.contract ??
        errors.customer_id ??
        errors.reservation ??
        errors.category_id;

    return (
        <>
            <Head title={`Entrega ${c.number}`} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={`Entrega da viatura, ${c.number}`}
                    description={`${c.customer?.name ?? '-'}. Categoria ${c.walk_in ? 'da viatura escolhida' : `reservada: ${c.reserved_category}${c.reserved_model ? `, ${c.reserved_model}` : ''}`}.`}
                />

                {firstError && (
                    <p className="rounded-xl border border-destructive/40 bg-destructive/10 p-4 text-sm">
                        {firstError}
                    </p>
                )}
                {customerBalance && (
                    <CustomerBalanceNotice
                        balance={customerBalance}
                        decimals={decimals}
                    />
                )}

                {eligibility &&
                    (eligibility.reasons.length > 0 ||
                        eligibility.warnings.length > 0) && (
                        <section
                            className={`rounded-xl border p-4 text-sm ${eligibility.eligible ? 'border-warning/40 bg-warning/10' : 'border-destructive/40 bg-destructive/10'}`}
                        >
                            <p className="mb-1 font-medium">
                                {eligibility.eligible
                                    ? 'Atenção'
                                    : 'O cliente ou o condutor não estão elegíveis'}
                            </p>
                            <ul className="list-disc pl-5">
                                {[
                                    ...eligibility.reasons,
                                    ...eligibility.warnings,
                                ].map((x) => (
                                    <li key={x}>{x}</li>
                                ))}
                            </ul>
                        </section>
                    )}

                <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
                    <div className="grid content-start gap-6">
                        <section className="grid gap-4 rounded-xl border bg-card p-4 sm:grid-cols-2 md:p-6">
                            <h2 className="font-medium sm:col-span-2">
                                Viatura
                            </h2>
                            <div className="sm:col-span-2">
                                <SimpleSelect
                                    id="vehicle_id"
                                    label="Viatura"
                                    value={data.vehicle_id}
                                    options={sorted}
                                    onChange={(v) => {
                                        const next = vehicles.find(
                                            (x) => x.value === v,
                                        );
                                        setData((d) => ({
                                            ...d,
                                            vehicle_id: v,
                                            out_km: next
                                                ? String(next.odometer_km)
                                                : d.out_km,
                                        }));
                                    }}
                                    error={errors.vehicle_id}
                                    placeholder={
                                        vehicles.length === 0
                                            ? 'Sem viaturas disponíveis'
                                            : 'Escolher viatura'
                                    }
                                />
                            </div>
                            {upgrade && (
                                <Field
                                    label="Motivo da troca de categoria ou modelo"
                                    name="upgrade_reason"
                                    error={errors.upgrade_reason}
                                    className="sm:col-span-2"
                                    hint="Sem custo adicional para o cliente (upgrade)."
                                >
                                    <Input
                                        id="upgrade_reason"
                                        maxLength={500}
                                        value={data.upgrade_reason}
                                        onChange={(e) =>
                                            set(
                                                'upgrade_reason',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            )}
                            <Field
                                label="Quilómetros de saída"
                                name="out_km"
                                error={errors.out_km}
                            >
                                <Input
                                    id="out_km"
                                    type="number"
                                    min={0}
                                    value={data.out_km}
                                    onChange={(e) =>
                                        set('out_km', e.target.value)
                                    }
                                />
                            </Field>
                            <SimpleSelect
                                id="out_fuel"
                                label="Combustível"
                                value={data.out_fuel}
                                options={fuelLevels}
                                onChange={(v) => set('out_fuel', v)}
                                error={errors.out_fuel}
                            />
                            {c.walk_in && (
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
                                            set(
                                                'expected_return_at',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            )}
                        </section>

                        <section className="grid gap-4 rounded-xl border bg-card p-4 md:p-6">
                            <h2 className="font-medium">Condutores</h2>
                            <SimpleSelect
                                id="driver_id"
                                label="Condutor principal"
                                value={data.driver_id}
                                options={drivers}
                                onChange={(v) => {
                                    set('driver_id', v);
                                    setAdditional((a) =>
                                        a.filter((x) => x !== v),
                                    );
                                }}
                                error={errors.driver_id}
                                placeholder={
                                    drivers.length === 0
                                        ? 'O cliente não tem condutores activos'
                                        : 'Escolher condutor'
                                }
                            />
                            {drivers.length > 1 && (
                                <Field
                                    label="Condutores adicionais"
                                    name="additional_drivers"
                                    optional
                                    error={
                                        errors.additional_drivers ??
                                        Object.entries(errors).find(([k]) =>
                                            k.startsWith('additional_drivers.'),
                                        )?.[1]
                                    }
                                >
                                    <div className="grid gap-2">
                                        {drivers
                                            .filter(
                                                (d) =>
                                                    d.value !== data.driver_id,
                                            )
                                            .map((d) => (
                                                <label
                                                    key={d.value}
                                                    className="flex items-center gap-2 text-sm"
                                                >
                                                    <Checkbox
                                                        checked={additional.includes(
                                                            d.value,
                                                        )}
                                                        onCheckedChange={(on) =>
                                                            setAdditional((a) =>
                                                                on === true
                                                                    ? [
                                                                          ...a,
                                                                          d.value,
                                                                      ]
                                                                    : a.filter(
                                                                          (x) =>
                                                                              x !==
                                                                              d.value,
                                                                      ),
                                                            )
                                                        }
                                                    />
                                                    {d.label}
                                                </label>
                                            ))}
                                    </div>
                                </Field>
                            )}
                        </section>

                        <section className="grid gap-4 rounded-xl border bg-card p-4 md:p-6">
                            <h2 className="font-medium">Danos já existentes</h2>
                            <DamagesEditor
                                damages={damages}
                                options={damageOptions}
                                onChange={setDamages}
                                errors={errors}
                            />
                        </section>

                        <section className="grid gap-4 rounded-xl border bg-card p-4 md:p-6">
                            <h2 className="font-medium">
                                Lista de verificação
                            </h2>
                            <ChecklistEditor
                                items={checklist}
                                value={marks}
                                onChange={setMarks}
                            />
                            {errors.checklist && (
                                <p className="text-sm text-destructive">
                                    {errors.checklist}
                                </p>
                            )}
                        </section>
                    </div>

                    <aside className="grid content-start gap-6">
                        <section className="grid gap-4 rounded-xl border bg-card p-4 md:p-6">
                            <h2 className="font-medium">Caução</h2>
                            <p className="text-sm">
                                {c.walk_in
                                    ? 'O valor da caução é calculado com o preço, na entrega.'
                                    : `Valor: ${money(c.deposit_amount)}`}
                            </p>
                            <SimpleSelect
                                id="deposit_method"
                                label="Forma"
                                value={data.deposit_method}
                                options={depositMethods}
                                onChange={(v) => set('deposit_method', v)}
                                error={errors.deposit_method}
                            />
                            <Field
                                label="Referência"
                                name="deposit_reference"
                                optional
                                error={errors.deposit_reference}
                            >
                                <Input
                                    id="deposit_reference"
                                    maxLength={100}
                                    value={data.deposit_reference}
                                    onChange={(e) =>
                                        set('deposit_reference', e.target.value)
                                    }
                                />
                            </Field>
                        </section>

                        {c.quote && (
                            <section className="rounded-xl border bg-card p-4 text-sm md:p-6">
                                <h2 className="mb-3 font-medium">
                                    Preço da reserva
                                </h2>
                                <div className="flex justify-between font-semibold">
                                    <span>Total</span>
                                    <span className="tabular-nums">
                                        {money(c.quote.total)}
                                    </span>
                                </div>
                                <p className="mt-2 text-xs text-muted-foreground">
                                    {c.quote.mileage.unlimited
                                        ? 'Quilometragem ilimitada.'
                                        : `${c.quote.mileage.included_km} km incluídos.`}
                                </p>
                            </section>
                        )}

                        <Button onClick={submit} disabled={processing}>
                            {processing ? <Spinner /> : <KeyRound />} Entregar
                            viatura
                        </Button>
                    </aside>
                </div>
            </div>
        </>
    );
}

RentalCheckOut.layout = {
    breadcrumbs: [{ title: 'Contratos', href: rentalsRoutes.index() }],
};

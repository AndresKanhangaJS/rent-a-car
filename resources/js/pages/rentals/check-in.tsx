import { Head, router } from '@inertiajs/react';
import { Undo2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import RentalActionController from '@/actions/App/Modules/Rentals/Http/Controllers/RentalActionController';
import { Field } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import {
    ChecklistEditor,
    DamagesEditor,
    fuelLabel,
    fuelLevels,
    payloadChecklist,
    SimpleSelect,
} from '@/components/rentals/fields';
import type { ChecklistInput, DamageInput } from '@/components/rentals/fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatDateTime, formatKm, formatMoney } from '@/lib/format';
import rentalsRoutes from '@/routes/rentals';
import type { Option } from '@/types';
import { csrf } from '../reservations/types';
import { nowLocal } from './types';
import type { DamageOptions, Settlement } from './types';

type Contract = {
    id: number;
    number: string;
    vehicle: string;
    checked_out_at: string | null;
    expected_return_at: string;
    out_km: number;
    out_fuel: number;
    return_branch_id: string;
    currency: string;
    prices_include_tax: boolean;
    existing_damages: string[];
};

type StatusOption = Option & { requires_reason: boolean; code: string };

type Preview = {
    settlement: Settlement | null;
    warnings: string[];
    errors: Record<string, string>;
};

export default function RentalCheckIn({
    contract: c,
    returnBranches,
    statuses,
    defaultStatusId,
    checklist,
    damageOptions,
    decimals,
    graceMinutes,
    canBackdate,
}: {
    contract: Contract;
    returnBranches: Option[];
    statuses: StatusOption[];
    defaultStatusId: string;
    checklist: (Option & {
        out_present: boolean | null;
        reference_amount: number | null;
    })[];
    damageOptions: DamageOptions;
    decimals: Record<string, number>;
    graceMinutes: number;
    canBackdate: boolean;
}) {
    const [data, setData] = useState({
        returned_at: nowLocal(),
        actual_return_branch_id: returnBranches.some(
            (b) => b.value === c.return_branch_id,
        )
            ? c.return_branch_id
            : (returnBranches[0]?.value ?? ''),
        in_km: '',
        in_fuel: String(c.out_fuel),
        vehicle_status_id: defaultStatusId,
        status_reason: '',
        return_time_reason: '',
    });
    const [damages, setDamages] = useState<DamageInput[]>([]);
    const [marks, setMarks] = useState<ChecklistInput>(() =>
        Object.fromEntries(
            checklist.map((i) => [
                i.value,
                { present: i.out_present ?? true, note: '', amount: '' },
            ]),
        ),
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const [preview, setPreview] = useState<Preview | null>(null);
    const [previewing, setPreviewing] = useState(false);
    const set = (key: keyof typeof data, value: string) =>
        setData((d) => ({ ...d, [key]: value }));

    const status = statuses.find((s) => s.value === data.vehicle_status_id);
    // C25: recuar a hora além da tolerância pede aprovação do gestor e motivo.
    const backdated =
        data.returned_at !== '' &&
        (new Date(nowLocal()).getTime() -
            new Date(data.returned_at).getTime()) /
            60000 >
            graceMinutes;
    const money = (v: number | null | undefined) =>
        formatMoney(v, c.currency, decimals[c.currency] ?? 2);
    const payload = {
        ...data,
        damages,
        checklist: payloadChecklist(marks, true),
    };
    const payloadKey = JSON.stringify(payload);

    useEffect(() => {
        if (data.in_km === '') {
            setPreview(null);

            return;
        }

        const t = setTimeout(async () => {
            setPreviewing(true);

            try {
                const response = await fetch(
                    RentalActionController.preview(c.id).url,
                    {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-XSRF-TOKEN': csrf(),
                        },
                        body: payloadKey,
                    },
                );
                const json = await response.json();
                setPreview(
                    response.ok
                        ? (json as Preview)
                        : {
                              settlement: null,
                              warnings: [],
                              errors: Object.fromEntries(
                                  Object.entries(
                                      (json.errors ?? {}) as Record<
                                          string,
                                          string[]
                                      >,
                                  ).map(([k, v]) => [k, v[0]]),
                              ),
                          },
                );
            } finally {
                setPreviewing(false);
            }
        }, 500);

        return () => clearTimeout(t);
    }, [payloadKey, data.in_km, c.id]);

    const submit = () =>
        router.post(RentalActionController.checkIn(c.id).url, payload, {
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: setErrors,
        });

    const s = preview?.settlement;

    return (
        <>
            <Head title={`Devolução ${c.number}`} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={`Devolução da viatura, ${c.number}`}
                    description={`${c.vehicle}. Entregue em ${formatDateTime(c.checked_out_at)} com ${formatKm(c.out_km)} e ${fuelLabel(c.out_fuel)}; devolução prevista ${formatDateTime(c.expected_return_at)}.`}
                />

                {(errors.contract ?? errors.vehicle) && (
                    <p className="rounded-xl border border-destructive/40 bg-destructive/10 p-4 text-sm">
                        {errors.contract ?? errors.vehicle}
                    </p>
                )}

                <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]">
                    <div className="grid content-start gap-6">
                        <section className="grid gap-4 rounded-xl border bg-card p-4 sm:grid-cols-2 md:p-6">
                            <h2 className="font-medium sm:col-span-2">
                                Chegada
                            </h2>
                            <Field
                                label="Hora da devolução"
                                name="returned_at"
                                error={errors.returned_at}
                            >
                                <Input
                                    id="returned_at"
                                    type="datetime-local"
                                    value={data.returned_at}
                                    onChange={(e) =>
                                        set('returned_at', e.target.value)
                                    }
                                />
                            </Field>
                            {backdated && (
                                <div className="sm:col-span-2">
                                    {canBackdate ? (
                                        <Field
                                            label="Motivo da hora de devolução"
                                            name="return_time_reason"
                                            error={errors.return_time_reason}
                                            hint={`A hora é mais de ${graceMinutes} min anterior a agora e fica registada com o motivo.`}
                                        >
                                            <Input
                                                id="return_time_reason"
                                                maxLength={500}
                                                value={data.return_time_reason}
                                                onChange={(e) =>
                                                    set(
                                                        'return_time_reason',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                    ) : (
                                        <p className="rounded-lg bg-warning/15 p-3 text-sm">
                                            Uma hora mais de {graceMinutes} min
                                            anterior a agora só pode ser
                                            registada pelo gestor.
                                        </p>
                                    )}
                                </div>
                            )}
                            <SimpleSelect
                                id="actual_return_branch_id"
                                label="Delegação de devolução"
                                value={data.actual_return_branch_id}
                                options={returnBranches}
                                onChange={(v) =>
                                    set('actual_return_branch_id', v)
                                }
                                error={errors.actual_return_branch_id}
                            />
                            <Field
                                label="Quilómetros de chegada"
                                name="in_km"
                                error={errors.in_km}
                                hint={`Na saída: ${formatKm(c.out_km)}`}
                            >
                                <Input
                                    id="in_km"
                                    type="number"
                                    min={c.out_km}
                                    value={data.in_km}
                                    onChange={(e) =>
                                        set('in_km', e.target.value)
                                    }
                                />
                            </Field>
                            <SimpleSelect
                                id="in_fuel"
                                label="Combustível"
                                value={data.in_fuel}
                                options={fuelLevels}
                                onChange={(v) => set('in_fuel', v)}
                                error={errors.in_fuel}
                            />
                            <SimpleSelect
                                id="vehicle_status_id"
                                label="Estado da viatura depois da devolução"
                                value={data.vehicle_status_id}
                                options={statuses}
                                onChange={(v) => set('vehicle_status_id', v)}
                                error={errors.vehicle_status_id}
                            />
                            {status?.requires_reason && (
                                <Field
                                    label="Motivo do estado"
                                    name="status_reason"
                                    error={errors.status_reason}
                                >
                                    <Input
                                        id="status_reason"
                                        maxLength={500}
                                        value={data.status_reason}
                                        onChange={(e) =>
                                            set('status_reason', e.target.value)
                                        }
                                    />
                                </Field>
                            )}
                        </section>

                        <section className="grid gap-4 rounded-xl border bg-card p-4 md:p-6">
                            <h2 className="font-medium">Danos novos</h2>
                            {c.existing_damages.length > 0 && (
                                <p className="text-xs text-muted-foreground">
                                    Registados na entrega:{' '}
                                    {c.existing_damages.join('; ')}.
                                </p>
                            )}
                            <DamagesEditor
                                damages={damages}
                                options={damageOptions}
                                onChange={setDamages}
                                errors={errors}
                            />
                            <p className="text-xs text-muted-foreground">
                                O valor dos danos é definido pelo gestor antes
                                do fecho.
                            </p>
                        </section>

                        <section className="grid gap-4 rounded-xl border bg-card p-4 md:p-6">
                            <h2 className="font-medium">
                                Lista de verificação
                            </h2>
                            <ChecklistEditor
                                items={checklist}
                                value={marks}
                                onChange={setMarks}
                                withAmount
                                currency={c.currency}
                                decimals={decimals[c.currency] ?? 2}
                            />
                            {Object.entries(errors)
                                .filter(([k]) => k.startsWith('checklist'))
                                .map(([k, v]) => (
                                    <p
                                        key={k}
                                        className="text-sm text-destructive"
                                    >
                                        {v}
                                    </p>
                                ))}
                        </section>
                    </div>

                    <aside className="grid content-start gap-6">
                        <section className="rounded-xl border bg-card p-4 text-sm md:p-6">
                            <div className="mb-3 flex items-center justify-between">
                                <h2 className="font-medium">Apuramento</h2>
                                {previewing && <Spinner />}
                            </div>
                            {!s ? (
                                <p className="text-muted-foreground">
                                    {preview &&
                                    Object.keys(preview.errors).length > 0
                                        ? Object.values(preview.errors)[0]
                                        : 'Indique os quilómetros de chegada para ver o valor final.'}
                                </p>
                            ) : (
                                <>
                                    <ul className="grid gap-1">
                                        {s.lines.map((l, i) => (
                                            <li
                                                key={i}
                                                className="flex justify-between gap-3"
                                            >
                                                <span>{l.description}</span>
                                                <span className="tabular-nums">
                                                    {money(l.gross)}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                    <dl className="mt-3 grid gap-1 border-t pt-3">
                                        <div className="flex justify-between">
                                            <dt>Imposto</dt>
                                            <dd className="tabular-nums">
                                                {money(s.tax_total)}
                                            </dd>
                                        </div>
                                        <div className="flex justify-between text-base font-semibold">
                                            <dt>Total</dt>
                                            <dd className="tabular-nums">
                                                {money(s.total)}
                                            </dd>
                                        </div>
                                    </dl>
                                    <p className="mt-3 text-xs text-muted-foreground">
                                        {formatKm(s.km.driven)} percorridos
                                        {s.km.included !== null &&
                                            `, ${formatKm(s.km.included)} incluídos`}
                                        {s.late.minutes > 0 &&
                                            `. Atraso: ${s.late.days} dia(s) e ${s.late.hours} hora(s)`}
                                        .
                                    </p>
                                    {preview.warnings.length > 0 && (
                                        <ul className="mt-3 list-disc rounded-lg bg-warning/15 py-2 pr-3 pl-7 text-xs">
                                            {preview.warnings.map((w) => (
                                                <li key={w}>{w}</li>
                                            ))}
                                        </ul>
                                    )}
                                </>
                            )}
                            <p className="mt-3 text-xs text-muted-foreground">
                                Valores introduzidos{' '}
                                {c.prices_include_tax
                                    ? 'com imposto incluído'
                                    : 'sem imposto'}
                                , como os preços do tarifário.
                            </p>
                        </section>

                        <Button onClick={submit} disabled={processing}>
                            {processing ? <Spinner /> : <Undo2 />} Registar
                            devolução
                        </Button>
                    </aside>
                </div>
            </div>
        </>
    );
}

RentalCheckIn.layout = {
    breadcrumbs: [{ title: 'Contratos', href: rentalsRoutes.index() }],
};

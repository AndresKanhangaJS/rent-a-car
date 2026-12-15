import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import VehicleController from '@/actions/App/Modules/Fleet/Http/Controllers/VehicleController';
import { Field } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import vehiclesRoutes from '@/routes/fleet/vehicles';
import type { Option } from '@/types';
import type { MakeOption, Vehicle } from '../types';

type Options = {
    branches: Option[];
    categories: Option[];
    makes: MakeOption[];
    fuels: Option[];
    transmissions: Option[];
    ownerships: Option[];
};

export default function VehicleForm({
    vehicle,
    options,
}: {
    vehicle: Vehicle | null;
    options: Options;
}) {
    const editing = vehicle !== null;
    const title = editing ? `Editar ${vehicle.plate}` : 'Nova viatura';
    const initialMake =
        options.makes.find((m) =>
            m.models.some((md) => md.value === String(vehicle?.model_id)),
        )?.value ?? '';
    const [make, setMake] = useState(initialMake);
    const [model, setModel] = useState(vehicle ? String(vehicle.model_id) : '');
    const [ownership, setOwnership] = useState(vehicle?.ownership ?? 'owned');
    const models = options.makes.find((m) => m.value === make)?.models ?? [];

    return (
        <>
            <Head title={title} />

            <div className="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={
                        editing
                            ? 'A delegação muda por transferência e a quilometragem por «Registar km».'
                            : 'A viatura fica «Disponível» na delegação escolhida.'
                    }
                />

                <Form
                    {...(editing
                        ? VehicleController.update.form(vehicle.id)
                        : VehicleController.store.form())}
                    className="space-y-8 rounded-xl border bg-card p-4 md:p-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <fieldset className="grid gap-5 md:grid-cols-3">
                                <legend className="mb-4 text-sm font-medium">
                                    Identificação
                                </legend>
                                <Field
                                    label="Matrícula"
                                    name="plate"
                                    error={errors.plate}
                                >
                                    <Input
                                        id="plate"
                                        name="plate"
                                        required
                                        maxLength={15}
                                        defaultValue={vehicle?.plate}
                                        className="font-mono uppercase"
                                        autoComplete="off"
                                    />
                                </Field>
                                <Field
                                    label="País da matrícula"
                                    name="plate_country"
                                    error={errors.plate_country}
                                    hint="AO para Angola; outro código de 2 letras para estrangeiras."
                                >
                                    <Input
                                        id="plate_country"
                                        name="plate_country"
                                        required
                                        maxLength={2}
                                        defaultValue={
                                            vehicle?.plate_country ?? 'AO'
                                        }
                                        className="font-mono uppercase"
                                    />
                                </Field>
                                <Field
                                    label="VIN (nº de quadro)"
                                    name="vin"
                                    error={errors.vin}
                                    hint="17 caracteres."
                                >
                                    <Input
                                        id="vin"
                                        name="vin"
                                        required
                                        maxLength={17}
                                        defaultValue={vehicle?.vin}
                                        className="font-mono uppercase"
                                        autoComplete="off"
                                    />
                                </Field>
                            </fieldset>

                            <fieldset className="grid gap-5 md:grid-cols-3">
                                <legend className="mb-4 text-sm font-medium">
                                    Classificação
                                </legend>
                                {!editing && (
                                    <SelectField
                                        label="Delegação"
                                        name="branch_id"
                                        error={errors.branch_id}
                                        options={options.branches}
                                        defaultValue={
                                            options.branches.length === 1
                                                ? options.branches[0].value
                                                : undefined
                                        }
                                    />
                                )}
                                <SelectField
                                    label="Categoria"
                                    name="category_id"
                                    error={errors.category_id}
                                    options={options.categories}
                                    defaultValue={
                                        vehicle
                                            ? String(vehicle.category_id)
                                            : undefined
                                    }
                                />
                                <Field label="Marca" name="make">
                                    <Select
                                        value={make}
                                        onValueChange={(value) => {
                                            setMake(value);
                                            setModel('');
                                        }}
                                    >
                                        <SelectTrigger
                                            id="make"
                                            className="w-full"
                                        >
                                            <SelectValue placeholder="Seleccione" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {options.makes.map((m) => (
                                                <SelectItem
                                                    key={m.value}
                                                    value={m.value}
                                                >
                                                    {m.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </Field>
                                <Field
                                    label="Modelo"
                                    name="model_id"
                                    error={errors.model_id}
                                >
                                    <Select
                                        name="model_id"
                                        value={model}
                                        onValueChange={setModel}
                                        disabled={make === ''}
                                        required
                                    >
                                        <SelectTrigger
                                            id="model_id"
                                            className="w-full"
                                        >
                                            <SelectValue
                                                placeholder={
                                                    make === ''
                                                        ? 'Escolha a marca'
                                                        : 'Seleccione'
                                                }
                                            />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {models.map((m) => (
                                                <SelectItem
                                                    key={m.value}
                                                    value={m.value}
                                                >
                                                    {m.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </Field>
                                <Field
                                    label="Ano"
                                    name="year"
                                    error={errors.year}
                                >
                                    <Input
                                        id="year"
                                        name="year"
                                        type="number"
                                        inputMode="numeric"
                                        required
                                        min={1980}
                                        defaultValue={vehicle?.year}
                                    />
                                </Field>
                                <Field
                                    label="Cor"
                                    name="colour"
                                    error={errors.colour}
                                >
                                    <Input
                                        id="colour"
                                        name="colour"
                                        required
                                        maxLength={40}
                                        defaultValue={vehicle?.colour}
                                    />
                                </Field>
                            </fieldset>

                            <fieldset className="grid gap-5 md:grid-cols-3">
                                <legend className="mb-4 text-sm font-medium">
                                    Características
                                </legend>
                                <SelectField
                                    label="Combustível"
                                    name="fuel_type"
                                    error={errors.fuel_type}
                                    options={options.fuels}
                                    defaultValue={vehicle?.fuel_type}
                                />
                                <SelectField
                                    label="Caixa"
                                    name="transmission"
                                    error={errors.transmission}
                                    options={options.transmissions}
                                    defaultValue={vehicle?.transmission}
                                />
                                <Field
                                    label="Lugares"
                                    name="seats"
                                    error={errors.seats}
                                >
                                    <Input
                                        id="seats"
                                        name="seats"
                                        type="number"
                                        inputMode="numeric"
                                        required
                                        min={1}
                                        max={60}
                                        defaultValue={vehicle?.seats ?? 5}
                                    />
                                </Field>
                                {!editing && (
                                    <Field
                                        label="Quilometragem actual"
                                        name="odometer_km"
                                        error={errors.odometer_km}
                                    >
                                        <Input
                                            id="odometer_km"
                                            name="odometer_km"
                                            type="number"
                                            inputMode="numeric"
                                            required
                                            min={0}
                                        />
                                    </Field>
                                )}
                            </fieldset>

                            <fieldset className="grid gap-5 md:grid-cols-3">
                                <legend className="mb-4 text-sm font-medium">
                                    Propriedade
                                </legend>
                                <Field
                                    label="Propriedade"
                                    name="ownership"
                                    error={errors.ownership}
                                >
                                    <Select
                                        name="ownership"
                                        value={ownership}
                                        onValueChange={setOwnership}
                                    >
                                        <SelectTrigger
                                            id="ownership"
                                            className="w-full"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {options.ownerships.map((o) => (
                                                <SelectItem
                                                    key={o.value}
                                                    value={o.value}
                                                >
                                                    {o.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </Field>
                                {ownership === 'leased' && (
                                    <Field
                                        label="Entidade de leasing"
                                        name="lessor"
                                        error={errors.lessor}
                                        className="md:col-span-2"
                                    >
                                        <Input
                                            id="lessor"
                                            name="lessor"
                                            required
                                            maxLength={120}
                                            defaultValue={vehicle?.lessor ?? ''}
                                        />
                                    </Field>
                                )}
                                <Field
                                    label="Observações"
                                    name="notes"
                                    error={errors.notes}
                                    optional
                                    className="md:col-span-3"
                                >
                                    <Input
                                        id="notes"
                                        name="notes"
                                        maxLength={1000}
                                        defaultValue={vehicle?.notes ?? ''}
                                    />
                                </Field>
                            </fieldset>

                            <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                                <Button variant="outline" asChild>
                                    <Link
                                        href={
                                            editing
                                                ? vehiclesRoutes.show(
                                                      vehicle.id,
                                                  )
                                                : vehiclesRoutes.index()
                                        }
                                    >
                                        Cancelar
                                    </Link>
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    {editing
                                        ? 'Guardar alterações'
                                        : 'Registar viatura'}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

function SelectField({
    label,
    name,
    error,
    options,
    defaultValue,
}: {
    label: string;
    name: string;
    error?: string;
    options: Option[];
    defaultValue?: string;
}) {
    return (
        <Field label={label} name={name} error={error}>
            <Select name={name} defaultValue={defaultValue} required>
                <SelectTrigger id={name} className="w-full">
                    <SelectValue placeholder="Seleccione" />
                </SelectTrigger>
                <SelectContent>
                    {options.map((o) => (
                        <SelectItem key={o.value} value={o.value}>
                            {o.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </Field>
    );
}

VehicleForm.layout = {
    breadcrumbs: [{ title: 'Viaturas', href: vehiclesRoutes.index() }],
};

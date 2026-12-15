import { Form, Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import CustomerController from '@/actions/App/Modules/Customers/Http/Controllers/CustomerController';
import { ActiveCheckbox } from '@/components/active-checkbox';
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
import customersRoutes from '@/routes/customers';
import type { Option } from '@/types';
import type { Customer } from './types';

type Options = { branches: Option[]; types: Option[]; documentTypes: Option[] };

export default function CustomerForm({
    customer,
    options,
}: {
    customer: Customer | null;
    options: Options;
}) {
    const editing = customer !== null;
    const [type, setType] = useState<string>(customer?.type ?? 'individual');
    const isCompany = type === 'company';
    const title = editing ? `Editar ${customer.name}` : 'Novo cliente';
    const flash = usePage().flash as {
        duplicate?: { id: number; name: string };
    };
    const ind = customer?.individual;
    const co = customer?.company;

    return (
        <>
            <Head title={title} />

            <div className="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={
                        editing
                            ? `${customer.type_label} · o tipo e a delegação não podem ser alterados.`
                            : 'Pesquise primeiro pelo documento ou NIF para evitar duplicados.'
                    }
                />

                {flash.duplicate && (
                    <p className="rounded-lg border border-warning/40 bg-warning/10 p-3 text-sm">
                        Já existe este cliente nesta delegação:{' '}
                        <Link
                            href={customersRoutes.show(flash.duplicate.id)}
                            className="font-medium underline underline-offset-4"
                        >
                            {flash.duplicate.name}
                        </Link>
                        .
                    </p>
                )}

                <Form
                    {...(editing
                        ? CustomerController.update.form(customer.id)
                        : CustomerController.store.form())}
                    className="space-y-8 rounded-xl border bg-card p-4 md:p-6"
                >
                    {({ processing, errors }) => (
                        <>
                            {!editing && (
                                <fieldset className="grid gap-5 md:grid-cols-2">
                                    <legend className="mb-4 text-sm font-medium">
                                        Tipo e delegação
                                    </legend>
                                    <Field
                                        label="Tipo de cliente"
                                        name="type"
                                        error={errors.type}
                                    >
                                        <Select
                                            name="type"
                                            value={type}
                                            onValueChange={setType}
                                        >
                                            <SelectTrigger
                                                id="type"
                                                className="w-full"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {options.types.map((o) => (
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
                                </fieldset>
                            )}

                            <fieldset className="grid gap-5 md:grid-cols-2">
                                <legend className="mb-4 text-sm font-medium">
                                    {isCompany ? 'Empresa' : 'Dados pessoais'}
                                </legend>
                                <Text
                                    label={
                                        isCompany
                                            ? 'Denominação'
                                            : 'Nome completo'
                                    }
                                    name="name"
                                    error={errors.name}
                                    value={customer?.name}
                                    required
                                    maxLength={150}
                                    className="md:col-span-2"
                                />
                                {isCompany ? (
                                    <>
                                        <Text
                                            label="NIF"
                                            name="nif"
                                            error={errors.nif}
                                            value={customer?.nif}
                                            required
                                            mono
                                        />
                                        <Text
                                            label="Nome comercial"
                                            name="trade_name"
                                            error={errors.trade_name}
                                            value={co?.trade_name}
                                            optional
                                        />
                                    </>
                                ) : (
                                    <>
                                        <Text
                                            label="Data de nascimento"
                                            name="birth_date"
                                            type="date"
                                            error={errors.birth_date}
                                            value={ind?.birth_date}
                                            required
                                        />
                                        <Text
                                            label="Nacionalidade"
                                            name="nationality"
                                            error={errors.nationality}
                                            value={ind?.nationality ?? 'AO'}
                                            required
                                            maxLength={2}
                                            mono
                                            hint="Código de 2 letras (AO, PT, ZA…)."
                                        />
                                        <SelectField
                                            label="Tipo de documento"
                                            name="id_document_type"
                                            error={errors.id_document_type}
                                            options={options.documentTypes}
                                            defaultValue={
                                                ind?.id_document_type ?? 'bi'
                                            }
                                        />
                                        <Text
                                            label="Número do documento"
                                            name="id_document_number"
                                            error={errors.id_document_number}
                                            value={ind?.id_document_number}
                                            required
                                            maxLength={30}
                                            mono
                                        />
                                        <Text
                                            label="País emissor"
                                            name="id_document_country"
                                            error={errors.id_document_country}
                                            value={
                                                ind?.id_document_country ?? 'AO'
                                            }
                                            required
                                            maxLength={2}
                                            mono
                                        />
                                        <Text
                                            label="Validade do documento"
                                            name="id_document_expires_on"
                                            type="date"
                                            error={
                                                errors.id_document_expires_on
                                            }
                                            value={ind?.id_document_expires_on}
                                            optional
                                        />
                                        <Text
                                            label="NIF"
                                            name="nif"
                                            error={errors.nif}
                                            value={customer?.nif}
                                            optional
                                            mono
                                        />
                                    </>
                                )}
                            </fieldset>

                            <fieldset className="grid gap-5 md:grid-cols-2">
                                <legend className="mb-4 text-sm font-medium">
                                    Contactos e morada
                                </legend>
                                <Text
                                    label="Telefone"
                                    name="phone"
                                    type="tel"
                                    error={errors.phone}
                                    value={customer?.phone}
                                    required
                                    maxLength={25}
                                />
                                <Text
                                    label="Email"
                                    name="email"
                                    type="email"
                                    error={errors.email}
                                    value={customer?.email}
                                    required={isCompany}
                                    optional={!isCompany}
                                    maxLength={150}
                                />
                                {isCompany && (
                                    <>
                                        <Text
                                            label="Pessoa de contacto"
                                            name="contact_name"
                                            error={errors.contact_name}
                                            value={co?.contact_name}
                                            required
                                        />
                                        <Text
                                            label="Telefone do contacto"
                                            name="contact_phone"
                                            type="tel"
                                            error={errors.contact_phone}
                                            value={co?.contact_phone}
                                            optional
                                        />
                                        <Text
                                            label="Email do contacto"
                                            name="contact_email"
                                            type="email"
                                            error={errors.contact_email}
                                            value={co?.contact_email}
                                            optional
                                        />
                                    </>
                                )}
                                <Text
                                    label={
                                        isCompany ? 'Morada da sede' : 'Morada'
                                    }
                                    name="address"
                                    error={errors.address}
                                    value={customer?.address}
                                    required
                                    maxLength={255}
                                    className="md:col-span-2"
                                />
                                <Text
                                    label="Cidade"
                                    name="city"
                                    error={errors.city}
                                    value={customer?.city}
                                    optional
                                />
                                <Text
                                    label="Província"
                                    name="province"
                                    error={errors.province}
                                    value={customer?.province}
                                    optional
                                />
                                <Text
                                    label="País"
                                    name="country"
                                    error={errors.country}
                                    value={customer?.country ?? 'AO'}
                                    required
                                    maxLength={2}
                                    mono
                                />
                            </fieldset>

                            {!editing && !isCompany && (
                                <fieldset className="grid gap-5 md:grid-cols-2">
                                    <legend className="mb-1 text-sm font-medium">
                                        Carta de condução
                                    </legend>
                                    <p className="text-sm text-muted-foreground md:col-span-2">
                                        Opcional. Se preenchida, o cliente fica
                                        como condutor principal (18 anos ou
                                        mais).
                                    </p>
                                    <Text
                                        label="Número da carta"
                                        name="licence_number"
                                        error={errors.licence_number}
                                        optional
                                        maxLength={30}
                                        mono
                                    />
                                    <Text
                                        label="País da carta"
                                        name="licence_country"
                                        error={errors.licence_country}
                                        value="AO"
                                        maxLength={2}
                                        mono
                                    />
                                    <Text
                                        label="Emitida em"
                                        name="licence_issued_on"
                                        type="date"
                                        error={errors.licence_issued_on}
                                    />
                                    <Text
                                        label="Válida até"
                                        name="licence_expires_on"
                                        type="date"
                                        error={errors.licence_expires_on}
                                    />
                                    <Text
                                        label="Categorias"
                                        name="licence_categories"
                                        error={errors.licence_categories}
                                        optional
                                        maxLength={50}
                                    />
                                </fieldset>
                            )}

                            <fieldset className="grid gap-5">
                                <legend className="mb-4 text-sm font-medium">
                                    Outros
                                </legend>
                                <ActiveCheckbox
                                    name="marketing_consent"
                                    label="Consente receber comunicações de marketing"
                                    defaultChecked={
                                        customer?.marketing_consent ?? false
                                    }
                                    hint="A data da decisão fica registada."
                                />
                                <Text
                                    label="Observações"
                                    name="notes"
                                    error={errors.notes}
                                    value={customer?.notes}
                                    optional
                                    maxLength={1000}
                                />
                            </fieldset>

                            <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                                <Button variant="outline" asChild>
                                    <Link
                                        href={
                                            editing
                                                ? customersRoutes.show(
                                                      customer.id,
                                                  )
                                                : customersRoutes.index()
                                        }
                                    >
                                        Cancelar
                                    </Link>
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    {editing
                                        ? 'Guardar alterações'
                                        : 'Registar cliente'}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

function Text({
    label,
    name,
    error,
    value,
    type = 'text',
    required = false,
    optional = false,
    maxLength,
    mono = false,
    hint,
    className,
}: {
    label: string;
    name: string;
    error?: string;
    value?: string | null;
    type?: string;
    required?: boolean;
    optional?: boolean;
    maxLength?: number;
    mono?: boolean;
    hint?: string;
    className?: string;
}) {
    return (
        <Field
            label={label}
            name={name}
            error={error}
            optional={optional}
            hint={hint}
            className={className}
        >
            <Input
                id={name}
                name={name}
                type={type}
                required={required}
                maxLength={maxLength}
                defaultValue={value ?? ''}
                className={mono ? 'font-mono uppercase' : undefined}
            />
        </Field>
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

CustomerForm.layout = {
    breadcrumbs: [{ title: 'Clientes', href: customersRoutes.index() }],
};

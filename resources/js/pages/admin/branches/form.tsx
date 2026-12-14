import { Form, Head, Link } from '@inertiajs/react';
import BranchController from '@/actions/App/Modules/Organization/Http/Controllers/BranchController';
import { Field } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import branchesRoutes from '@/routes/admin/branches';
import type { Option } from '@/types';
import type { Branch } from './types';

export default function BranchForm({
    branch,
    provinces,
}: {
    branch: Branch | null;
    provinces: Option[];
}) {
    const editing = branch !== null;
    const title = editing ? `Editar ${branch.name}` : 'Nova delegação';

    return (
        <>
            <Head title={title} />

            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={
                        editing
                            ? `Código ${branch.code} — não pode ser alterado.`
                            : 'Registe um novo polo ou delegação.'
                    }
                />

                <Form
                    {...(editing
                        ? BranchController.update.form(branch.id)
                        : BranchController.store.form())}
                    className="space-y-8 rounded-xl border bg-card p-4 md:p-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <fieldset className="grid gap-5 md:grid-cols-2">
                                <legend className="sr-only">
                                    Identificação
                                </legend>
                                {!editing && (
                                    <Field
                                        label="Código"
                                        name="code"
                                        error={errors.code}
                                        hint="Ex.: LDA-01. Letras maiúsculas, números e hífen."
                                    >
                                        <Input
                                            id="code"
                                            name="code"
                                            required
                                            maxLength={10}
                                            className="font-mono uppercase"
                                            autoComplete="off"
                                        />
                                    </Field>
                                )}
                                <Field
                                    label="Nome"
                                    name="name"
                                    error={errors.name}
                                    className={editing ? 'md:col-span-2' : ''}
                                >
                                    <Input
                                        id="name"
                                        name="name"
                                        required
                                        maxLength={120}
                                        defaultValue={branch?.name}
                                    />
                                </Field>
                                <Field
                                    label="Província"
                                    name="province"
                                    error={errors.province}
                                >
                                    <Select
                                        name="province"
                                        defaultValue={branch?.province}
                                        required
                                    >
                                        <SelectTrigger
                                            id="province"
                                            className="w-full"
                                        >
                                            <SelectValue placeholder="Seleccione a província" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {provinces.map((p) => (
                                                <SelectItem
                                                    key={p.value}
                                                    value={p.value}
                                                >
                                                    {p.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </Field>
                                <Field
                                    label="Município"
                                    name="municipality"
                                    error={errors.municipality}
                                    optional
                                >
                                    <Input
                                        id="municipality"
                                        name="municipality"
                                        maxLength={120}
                                        defaultValue={
                                            branch?.municipality ?? ''
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Morada"
                                    name="address"
                                    error={errors.address}
                                    optional
                                    className="md:col-span-2"
                                >
                                    <Input
                                        id="address"
                                        name="address"
                                        maxLength={255}
                                        defaultValue={branch?.address ?? ''}
                                    />
                                </Field>
                                <Field
                                    label="Telefone"
                                    name="phone"
                                    error={errors.phone}
                                    optional
                                    hint="+244 9XX XXX XXX"
                                >
                                    <Input
                                        id="phone"
                                        name="phone"
                                        type="tel"
                                        inputMode="tel"
                                        defaultValue={branch?.phone ?? ''}
                                        placeholder="+244 9XX XXX XXX"
                                    />
                                </Field>
                                <Field
                                    label="Email"
                                    name="email"
                                    error={errors.email}
                                    optional
                                >
                                    <Input
                                        id="email"
                                        name="email"
                                        type="email"
                                        defaultValue={branch?.email ?? ''}
                                    />
                                </Field>
                            </fieldset>

                            <div className="flex items-start gap-3 rounded-lg border p-4">
                                <Checkbox
                                    id="is_headquarters"
                                    name="is_headquarters"
                                    value="1"
                                    defaultChecked={branch?.is_headquarters}
                                />
                                <div className="grid gap-1">
                                    <Label htmlFor="is_headquarters">
                                        Sede
                                    </Label>
                                    <p className="text-sm text-muted-foreground">
                                        Só pode existir uma sede. Ao marcar esta
                                        delegação, a sede actual deixa de o ser.
                                    </p>
                                </div>
                            </div>

                            <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                                <Button variant="outline" asChild>
                                    <Link href={branchesRoutes.index()}>
                                        Cancelar
                                    </Link>
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    {editing
                                        ? 'Guardar alterações'
                                        : 'Criar delegação'}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

BranchForm.layout = {
    breadcrumbs: [{ title: 'Delegações', href: branchesRoutes.index() }],
};

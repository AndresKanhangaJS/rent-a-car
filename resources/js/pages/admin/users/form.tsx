import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import UserController from '@/actions/App/Modules/Identity/Http/Controllers/UserController';
import { Field } from '@/components/form-field';
import InputError from '@/components/input-error';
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
import usersRoutes from '@/routes/admin/users';
import type { BranchSummary } from '@/types';
import type { ManagedUser, RoleOption } from './types';

export default function UserForm({
    user,
    roles,
    branches,
}: {
    user: ManagedUser | null;
    roles: RoleOption[];
    branches: BranchSummary[];
}) {
    const editing = user !== null;
    const accessLocked = editing && !user.can.manage_access;
    const [role, setRole] = useState(user?.role ?? '');
    const selectedRole = roles.find((r) => r.value === role);
    const assigned = new Set(user?.branches?.map((b) => b.id));
    const title = editing ? `Editar ${user.name}` : 'Novo utilizador';

    return (
        <>
            <Head title={title} />

            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={title}
                    description={
                        editing
                            ? 'Dados, papel e delegações do colaborador.'
                            : 'O colaborador recebe um email de convite para definir a password.'
                    }
                />

                <Form
                    {...(editing
                        ? UserController.update.form(user.id)
                        : UserController.store.form())}
                    className="space-y-8 rounded-xl border bg-card p-4 md:p-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <fieldset className="grid gap-5 md:grid-cols-2">
                                <legend className="mb-4 text-sm font-medium">
                                    Dados pessoais
                                </legend>
                                <Field
                                    label="Nome"
                                    name="name"
                                    error={errors.name}
                                >
                                    <Input
                                        id="name"
                                        name="name"
                                        required
                                        maxLength={120}
                                        defaultValue={user?.name}
                                        autoComplete="off"
                                    />
                                </Field>
                                <Field
                                    label="Email"
                                    name="email"
                                    error={errors.email}
                                    hint={
                                        editing
                                            ? 'Ao alterar, o email terá de ser novamente verificado.'
                                            : undefined
                                    }
                                >
                                    <Input
                                        id="email"
                                        name="email"
                                        type="email"
                                        required
                                        defaultValue={user?.email}
                                        autoComplete="off"
                                    />
                                </Field>
                            </fieldset>

                            <fieldset
                                className="grid gap-5"
                                disabled={accessLocked}
                            >
                                <legend className="mb-4 text-sm font-medium">
                                    Acesso
                                </legend>
                                {accessLocked && (
                                    <>
                                        <p className="rounded-md bg-muted px-3 py-2 text-sm text-muted-foreground">
                                            Não pode alterar o seu próprio papel
                                            nem as suas delegações.
                                        </p>
                                        {/* Campos desactivados não são submetidos: reenvia os valores actuais. */}
                                        <input
                                            type="hidden"
                                            name="role"
                                            value={user.role ?? ''}
                                        />
                                        {user.branches?.map((b) => (
                                            <input
                                                key={b.id}
                                                type="hidden"
                                                name="branches[]"
                                                value={b.id}
                                            />
                                        ))}
                                    </>
                                )}
                                <Field
                                    label="Papel"
                                    name="role"
                                    error={errors.role}
                                >
                                    <Select
                                        name="role"
                                        value={role}
                                        onValueChange={setRole}
                                        required
                                        disabled={accessLocked}
                                    >
                                        <SelectTrigger
                                            id="role"
                                            className="w-full md:w-80"
                                        >
                                            <SelectValue placeholder="Seleccione o papel" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {roles.map((r) => (
                                                <SelectItem
                                                    key={r.value}
                                                    value={r.value}
                                                >
                                                    {r.label}
                                                    {r.global && (
                                                        <span className="text-muted-foreground">
                                                            {' '}
                                                            (todas as
                                                            delegações)
                                                        </span>
                                                    )}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </Field>

                                {selectedRole && !selectedRole.global && (
                                    <div className="grid gap-3">
                                        <Label>Delegações</Label>
                                        <div className="grid gap-2 sm:grid-cols-2">
                                            {branches.map((branch) => (
                                                <label
                                                    key={branch.id}
                                                    className="flex cursor-pointer items-center gap-3 rounded-lg border p-3 text-sm has-[[data-state=checked]]:border-primary/50 has-[[data-state=checked]]:bg-primary/5"
                                                >
                                                    <Checkbox
                                                        name="branches[]"
                                                        value={String(
                                                            branch.id,
                                                        )}
                                                        defaultChecked={assigned.has(
                                                            branch.id,
                                                        )}
                                                        disabled={accessLocked}
                                                    />
                                                    <span>
                                                        {branch.name}
                                                        <span className="ml-1 font-mono text-xs text-muted-foreground">
                                                            {branch.code}
                                                        </span>
                                                    </span>
                                                </label>
                                            ))}
                                        </div>
                                        <InputError
                                            message={
                                                errors.branches ??
                                                errors['branches.0']
                                            }
                                        />
                                    </div>
                                )}
                                {selectedRole?.global && (
                                    <p className="text-sm text-muted-foreground">
                                        Este papel tem acesso a todas as
                                        delegações.
                                    </p>
                                )}
                            </fieldset>

                            <InputError message={errors.user} />

                            <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                                <Button variant="outline" asChild>
                                    <Link href={usersRoutes.index()}>
                                        Cancelar
                                    </Link>
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    {editing
                                        ? 'Guardar alterações'
                                        : 'Criar e enviar convite'}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

UserForm.layout = {
    breadcrumbs: [{ title: 'Utilizadores', href: usersRoutes.index() }],
};

import { Head } from '@inertiajs/react';
import { Check, Minus } from 'lucide-react';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import rolesRoutes from '@/routes/admin/roles';

type Role = {
    value: string;
    label: string;
    global: boolean;
    requires_mfa: boolean;
    permissions: string[];
};
type Permission = { value: string; label: string; group: string };

export default function RolesIndex({
    roles,
    permissions,
}: {
    roles: Role[];
    permissions: Permission[];
}) {
    const groups = [...new Set(permissions.map((p) => p.group))];

    return (
        <>
            <Head title="Papéis e permissões" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Papéis e permissões"
                    description="Os papéis são definidos pela organização e mantidos pela equipa técnica. Cada colaborador tem um papel."
                />

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {roles.map((role) => (
                        <div
                            key={role.value}
                            className="rounded-xl border bg-card p-4"
                        >
                            <p className="font-medium">{role.label}</p>
                            <div className="mt-2 flex flex-wrap gap-1.5">
                                <StatusBadge tone="neutral">
                                    {role.global
                                        ? 'Todas as delegações'
                                        : 'Delegações afectas'}
                                </StatusBadge>
                                {role.requires_mfa && (
                                    <StatusBadge tone="warning">
                                        MFA obrigatório
                                    </StatusBadge>
                                )}
                            </div>
                        </div>
                    ))}
                </div>

                <div className="rounded-xl border bg-card">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="sticky left-0 min-w-56 bg-card">
                                    Permissão
                                </TableHead>
                                {roles.map((role) => (
                                    <TableHead
                                        key={role.value}
                                        className="text-center normal-case"
                                    >
                                        {role.label}
                                    </TableHead>
                                ))}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {groups.map((group) => (
                                <PermissionGroup
                                    key={group}
                                    group={group}
                                    permissions={permissions.filter(
                                        (p) => p.group === group,
                                    )}
                                    roles={roles}
                                />
                            ))}
                        </TableBody>
                    </Table>
                </div>
            </div>
        </>
    );
}

function PermissionGroup({
    group,
    permissions,
    roles,
}: {
    group: string;
    permissions: Permission[];
    roles: Role[];
}) {
    return (
        <>
            <TableRow className="bg-muted/40 hover:bg-muted/40">
                <TableCell
                    colSpan={roles.length + 1}
                    className="py-2 text-xs font-semibold tracking-wide uppercase"
                >
                    {group}
                </TableCell>
            </TableRow>
            {permissions.map((permission) => (
                <TableRow key={permission.value}>
                    <TableCell className="sticky left-0 bg-card">
                        <div>{permission.label}</div>
                        <div className="font-mono text-xs text-muted-foreground">
                            {permission.value}
                        </div>
                    </TableCell>
                    {roles.map((role) => (
                        <TableCell key={role.value} className="text-center">
                            {role.permissions.includes(permission.value) ? (
                                <Check
                                    className="mx-auto size-4 text-success"
                                    aria-label="Permitido"
                                />
                            ) : (
                                <Minus
                                    className="mx-auto size-4 text-muted-foreground/40"
                                    aria-label="Não permitido"
                                />
                            )}
                        </TableCell>
                    ))}
                </TableRow>
            ))}
        </>
    );
}

RolesIndex.layout = {
    breadcrumbs: [{ title: 'Papéis e permissões', href: rolesRoutes.index() }],
};

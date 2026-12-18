import { Form, Head, Link, router } from '@inertiajs/react';
import { Ban, CircleCheck, Pencil, Plus, Receipt } from 'lucide-react';
import { useState } from 'react';
import BlockController from '@/actions/App/Modules/Customers/Http/Controllers/BlockController';
import CustomerController from '@/actions/App/Modules/Customers/Http/Controllers/CustomerController';
import DriverController from '@/actions/App/Modules/Customers/Http/Controllers/DriverController';
import { ActiveCheckbox } from '@/components/active-checkbox';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Field } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { CustomerBalanceNotice } from '@/components/payments/customer-balance-notice';
import type { CustomerBalance } from '@/components/payments/customer-balance-notice';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { formatDate, formatDateTime } from '@/lib/format';
import customersRoutes from '@/routes/customers';
import type { Option } from '@/types';
import { expiryLabel, statusTone } from './types';
import type { Customer, Driver, Expiry } from './types';

type BlockEntry = {
    id: number;
    action: 'block' | 'unblock';
    reason: string;
    notes: string | null;
    author: string | null;
    created_at: string;
};

type Eligibility = { eligible: boolean; reasons: string[]; warnings: string[] };

export default function CustomerShow({
    customer,
    drivers,
    blocks,
    eligibility,
    blockReasons,
    balance,
    decimals,
}: {
    balance: CustomerBalance[] | null;
    decimals: Record<string, number>;
    customer: Customer;
    drivers: Driver[];
    blocks: BlockEntry[];
    eligibility: Eligibility;
    blockReasons: Option[];
}) {
    const [driverDialog, setDriverDialog] = useState<Driver | 'new' | null>(
        null,
    );
    const [blockDialog, setBlockDialog] = useState(false);
    const [fiscalDialog, setFiscalDialog] = useState(false);
    const [statusConfirm, setStatusConfirm] = useState(false);
    const [processing, setProcessing] = useState(false);
    const ind = customer.individual;
    const co = customer.company;
    const canUpdate = customer.can.update === true;

    const toggleStatus = () =>
        router.patch(
            customersRoutes.status(customer.id).url,
            { active: customer.status === 'inactive' },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => {
                    setProcessing(false);
                    setStatusConfirm(false);
                },
            },
        );

    return (
        <>
            <Head title={customer.name} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={customer.name}
                    description={`${customer.type_label}, delegação ${customer.branch?.name ?? ''}`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {customer.can.block &&
                                customer.status !== 'inactive' && (
                                    <Button
                                        variant={
                                            customer.status === 'blocked'
                                                ? 'outline'
                                                : 'destructive'
                                        }
                                        onClick={() => setBlockDialog(true)}
                                    >
                                        {customer.status === 'blocked' ? (
                                            <>
                                                <CircleCheck /> Desbloquear
                                            </>
                                        ) : (
                                            <>
                                                <Ban /> Bloquear
                                            </>
                                        )}
                                    </Button>
                                )}
                            {canUpdate && customer.status !== 'blocked' && (
                                <Button
                                    variant="outline"
                                    onClick={() => setStatusConfirm(true)}
                                >
                                    {customer.status === 'inactive'
                                        ? 'Reactivar'
                                        : 'Desactivar'}
                                </Button>
                            )}
                            {!canUpdate && customer.can.update_fiscal && (
                                <Button
                                    variant="outline"
                                    onClick={() => setFiscalDialog(true)}
                                >
                                    <Receipt /> Dados fiscais
                                </Button>
                            )}
                            {canUpdate && (
                                <Button variant="outline" asChild>
                                    <Link
                                        href={customersRoutes.edit(customer.id)}
                                    >
                                        <Pencil /> Editar
                                    </Link>
                                </Button>
                            )}
                        </div>
                    }
                />

                {(eligibility.reasons.length > 0 ||
                    eligibility.warnings.length > 0) && (
                    <section
                        className={`rounded-xl border p-4 text-sm ${eligibility.eligible ? 'border-warning/40 bg-warning/10' : 'border-destructive/40 bg-destructive/10'}`}
                    >
                        <p className="mb-1 font-medium">
                            {eligibility.eligible
                                ? 'Atenção'
                                : 'Não elegível para reservas e contratos'}
                        </p>
                        <ul className="list-disc pl-5">
                            {[
                                ...eligibility.reasons,
                                ...eligibility.warnings,
                            ].map((r) => (
                                <li key={r}>{r}</li>
                            ))}
                        </ul>
                    </section>
                )}

                {balance && (
                    <CustomerBalanceNotice
                        balance={balance}
                        decimals={decimals}
                    />
                )}

                <div className="grid gap-6 lg:grid-cols-3">
                    <section className="rounded-xl border bg-card p-4 md:p-6">
                        <div className="mb-4 flex items-center justify-between">
                            <h2 className="font-medium">Dados</h2>
                            <StatusBadge tone={statusTone[customer.status]}>
                                {customer.status_label}
                            </StatusBadge>
                        </div>
                        <dl className="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                            {ind && (
                                <>
                                    <Item label={ind.id_document_type_label}>
                                        <span className="font-mono">
                                            {ind.id_document_number} (
                                            {ind.id_document_country})
                                        </span>
                                    </Item>
                                    <Item label="Validade">
                                        {formatDate(ind.id_document_expires_on)}
                                        <ExpiryBadge
                                            expiry={ind.id_document_expiry}
                                        />
                                    </Item>
                                    <Item label="Nascimento">
                                        {formatDate(ind.birth_date)}
                                    </Item>
                                    <Item label="Nacionalidade">
                                        {ind.nationality}
                                    </Item>
                                </>
                            )}
                            <Item label="NIF">
                                <span className="font-mono">
                                    {customer.nif ?? '-'}
                                </span>
                            </Item>
                            <Item label="Telefone">{customer.phone}</Item>
                            <Item label="Email" wide>
                                {customer.email ?? '-'}
                            </Item>
                            {co && (
                                <>
                                    <Item label="Nome comercial">
                                        {co.trade_name ?? '-'}
                                    </Item>
                                    <Item label="Contacto">
                                        {co.contact_name}
                                        {co.contact_phone &&
                                            `, ${co.contact_phone}`}
                                    </Item>
                                </>
                            )}
                            <Item label="Morada" wide>
                                {customer.address}
                                {customer.city && `, ${customer.city}`}
                                {customer.province &&
                                    `, ${customer.province}`}{' '}
                                ({customer.country})
                            </Item>
                            <Item label="Marketing" wide>
                                {customer.marketing_consent
                                    ? 'Consentiu'
                                    : 'Não consentiu'}
                                {customer.marketing_consent_at &&
                                    ` em ${formatDateTime(customer.marketing_consent_at)}`}
                            </Item>
                            {customer.notes && (
                                <Item label="Observações" wide>
                                    {customer.notes}
                                </Item>
                            )}
                        </dl>
                    </section>

                    <section className="rounded-xl border bg-card p-4 md:p-6 lg:col-span-2">
                        <div className="mb-4 flex items-center justify-between">
                            <h2 className="font-medium">Condutores</h2>
                            {canUpdate && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setDriverDialog('new')}
                                >
                                    <Plus /> Condutor
                                </Button>
                            )}
                        </div>
                        {drivers.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Sem condutores registados.
                            </p>
                        ) : (
                            <ul className="divide-y text-sm">
                                {drivers.map((d) => (
                                    <li
                                        key={d.id}
                                        className="flex flex-wrap items-center justify-between gap-2 py-2"
                                    >
                                        <div>
                                            <div className="flex items-center gap-2 font-medium">
                                                {d.full_name}
                                                {d.is_primary && (
                                                    <StatusBadge tone="info">
                                                        Principal
                                                    </StatusBadge>
                                                )}
                                                {!d.is_active && (
                                                    <StatusBadge tone="neutral">
                                                        Inactivo
                                                    </StatusBadge>
                                                )}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                Carta{' '}
                                                <span className="font-mono">
                                                    {d.licence_number}
                                                </span>{' '}
                                                ({d.licence_country}), válida
                                                até{' '}
                                                {formatDate(
                                                    d.licence_expires_on,
                                                )}
                                                <ExpiryBadge
                                                    expiry={d.licence_expiry}
                                                />
                                            </div>
                                        </div>
                                        {canUpdate && (
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Editar ${d.full_name}`}
                                                onClick={() =>
                                                    setDriverDialog(d)
                                                }
                                            >
                                                <Pencil />
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <section className="rounded-xl border bg-card p-4 md:p-6 lg:col-span-3">
                        <h2 className="mb-4 font-medium">
                            Histórico de bloqueios
                        </h2>
                        {blocks.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Sem bloqueios.
                            </p>
                        ) : (
                            <ol className="space-y-2 text-sm">
                                {blocks.map((b) => (
                                    <li
                                        key={b.id}
                                        className="flex flex-wrap items-start justify-between gap-2"
                                    >
                                        <div>
                                            <StatusBadge
                                                tone={
                                                    b.action === 'block'
                                                        ? 'danger'
                                                        : 'success'
                                                }
                                            >
                                                {b.action === 'block'
                                                    ? 'Bloqueado'
                                                    : 'Desbloqueado'}
                                            </StatusBadge>{' '}
                                            {b.reason}
                                            {b.notes && (
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    ({b.notes})
                                                </span>
                                            )}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {formatDateTime(b.created_at)}, por{' '}
                                            {b.author ?? 'Sistema'}
                                        </div>
                                    </li>
                                ))}
                            </ol>
                        )}
                    </section>
                </div>
            </div>

            {driverDialog !== null && (
                <DriverDialog
                    customer={customer}
                    driver={driverDialog === 'new' ? null : driverDialog}
                    onClose={() => setDriverDialog(null)}
                />
            )}

            {blockDialog && (
                <BlockDialog
                    customer={customer}
                    reasons={blockReasons}
                    onClose={() => setBlockDialog(false)}
                />
            )}

            {fiscalDialog && (
                <FiscalDialog
                    customer={customer}
                    onClose={() => setFiscalDialog(false)}
                />
            )}

            <ConfirmDialog
                open={statusConfirm}
                onOpenChange={setStatusConfirm}
                title={
                    customer.status === 'inactive'
                        ? 'Reactivar cliente?'
                        : 'Desactivar cliente?'
                }
                description={
                    customer.status === 'inactive'
                        ? 'O cliente volta a poder ser usado em reservas e contratos.'
                        : 'O cliente deixa de poder ser usado em reservas e contratos. O histórico mantém-se.'
                }
                confirmLabel={
                    customer.status === 'inactive' ? 'Reactivar' : 'Desactivar'
                }
                destructive={customer.status !== 'inactive'}
                processing={processing}
                onConfirm={toggleStatus}
            />
        </>
    );
}

function Item({
    label,
    children,
    wide = false,
}: {
    label: string;
    children: React.ReactNode;
    wide?: boolean;
}) {
    return (
        <div className={wide ? 'col-span-2' : undefined}>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium">{children}</dd>
        </div>
    );
}

function ExpiryBadge({ expiry }: { expiry: Expiry }) {
    if (!expiry) {
        return null;
    }

    return (
        <StatusBadge
            tone={expiry === 'expired' ? 'danger' : 'warning'}
            className="ml-2"
        >
            {expiryLabel[expiry]}
        </StatusBadge>
    );
}

function DriverDialog({
    customer,
    driver,
    onClose,
}: {
    customer: Customer;
    driver: Driver | null;
    onClose: () => void;
}) {
    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {driver
                            ? `Editar ${driver.full_name}`
                            : 'Novo condutor'}
                    </DialogTitle>
                    <DialogDescription>
                        O condutor tem de ter pelo menos 18 anos.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...(driver
                        ? DriverController.update.form({
                              customer: customer.id,
                              driver: driver.id,
                          })
                        : DriverController.store.form(customer.id))}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label="Nome completo"
                                    name="full_name"
                                    error={errors.full_name}
                                    className="sm:col-span-2"
                                >
                                    <Input
                                        id="full_name"
                                        name="full_name"
                                        required
                                        maxLength={150}
                                        defaultValue={driver?.full_name}
                                    />
                                </Field>
                                <Field
                                    label="Data de nascimento"
                                    name="birth_date"
                                    error={errors.birth_date}
                                >
                                    <Input
                                        id="birth_date"
                                        name="birth_date"
                                        type="date"
                                        required
                                        defaultValue={driver?.birth_date}
                                    />
                                </Field>
                                <Field
                                    label="Número da carta"
                                    name="licence_number"
                                    error={errors.licence_number}
                                >
                                    <Input
                                        id="licence_number"
                                        name="licence_number"
                                        required
                                        maxLength={30}
                                        className="font-mono uppercase"
                                        defaultValue={driver?.licence_number}
                                    />
                                </Field>
                                <Field
                                    label="País da carta"
                                    name="licence_country"
                                    error={errors.licence_country}
                                >
                                    <Input
                                        id="licence_country"
                                        name="licence_country"
                                        required
                                        maxLength={2}
                                        className="font-mono uppercase"
                                        defaultValue={
                                            driver?.licence_country ?? 'AO'
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Categorias"
                                    name="licence_categories"
                                    error={errors.licence_categories}
                                    optional
                                >
                                    <Input
                                        id="licence_categories"
                                        name="licence_categories"
                                        maxLength={50}
                                        defaultValue={
                                            driver?.licence_categories ?? ''
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Emitida em"
                                    name="licence_issued_on"
                                    error={errors.licence_issued_on}
                                >
                                    <Input
                                        id="licence_issued_on"
                                        name="licence_issued_on"
                                        type="date"
                                        required
                                        defaultValue={driver?.licence_issued_on}
                                    />
                                </Field>
                                <Field
                                    label="Válida até"
                                    name="licence_expires_on"
                                    error={errors.licence_expires_on}
                                >
                                    <Input
                                        id="licence_expires_on"
                                        name="licence_expires_on"
                                        type="date"
                                        required
                                        defaultValue={
                                            driver?.licence_expires_on
                                        }
                                    />
                                </Field>
                            </div>
                            <ActiveCheckbox
                                name="is_primary"
                                label="Condutor principal"
                                defaultChecked={driver?.is_primary ?? false}
                            />
                            <ActiveCheckbox
                                label="Activo"
                                defaultChecked={driver?.is_active ?? true}
                            />
                            <DialogFooter>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Guardar
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function BlockDialog({
    customer,
    reasons,
    onClose,
}: {
    customer: Customer;
    reasons: Option[];
    onClose: () => void;
}) {
    const blocking = customer.status !== 'blocked';

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {blocking ? 'Bloquear' : 'Desbloquear'} {customer.name}
                    </DialogTitle>
                    <DialogDescription>
                        {blocking
                            ? 'Um cliente bloqueado não pode ser usado em reservas nem contratos.'
                            : 'O cliente volta a poder ser usado em reservas e contratos.'}
                    </DialogDescription>
                </DialogHeader>
                {reasons.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Não há motivos activos. A sede tem de criar a lista de
                        motivos de bloqueio.
                    </p>
                ) : (
                    <Form
                        {...(blocking
                            ? BlockController.block.form(customer.id)
                            : BlockController.unblock.form(customer.id))}
                        options={{ preserveScroll: true }}
                        onSuccess={onClose}
                        className="grid gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <Field
                                    label="Motivo"
                                    name="reason_id"
                                    error={errors.reason_id}
                                >
                                    <Select name="reason_id" required>
                                        <SelectTrigger
                                            id="reason_id"
                                            className="w-full"
                                        >
                                            <SelectValue placeholder="Seleccione" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {reasons.map((r) => (
                                                <SelectItem
                                                    key={r.value}
                                                    value={r.value}
                                                >
                                                    {r.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </Field>
                                <Field
                                    label="Observação"
                                    name="notes"
                                    error={errors.notes}
                                    optional
                                >
                                    <Input
                                        id="notes"
                                        name="notes"
                                        maxLength={500}
                                    />
                                </Field>
                                <DialogFooter>
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        variant={
                                            blocking ? 'destructive' : 'default'
                                        }
                                    >
                                        {processing && <Spinner />}
                                        {blocking ? 'Bloquear' : 'Desbloquear'}
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                )}
            </DialogContent>
        </Dialog>
    );
}

function FiscalDialog({
    customer,
    onClose,
}: {
    customer: Customer;
    onClose: () => void;
}) {
    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Dados fiscais</DialogTitle>
                    <DialogDescription>
                        Denominação, NIF e morada usados na facturação.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...CustomerController.updateFiscal.form(customer.id)}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            {(
                                [
                                    [
                                        'name',
                                        'Nome / denominação',
                                        customer.name,
                                    ],
                                    ['nif', 'NIF', customer.nif],
                                    ['address', 'Morada', customer.address],
                                    ['city', 'Cidade', customer.city],
                                    [
                                        'province',
                                        'Província',
                                        customer.province,
                                    ],
                                    ['country', 'País', customer.country],
                                ] as const
                            ).map(([name, label, value]) => (
                                <Field
                                    key={name}
                                    label={label}
                                    name={name}
                                    error={errors[name]}
                                >
                                    <Input
                                        id={name}
                                        name={name}
                                        defaultValue={value ?? ''}
                                    />
                                </Field>
                            ))}
                            <DialogFooter>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Guardar
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

CustomerShow.layout = {
    breadcrumbs: [{ title: 'Clientes', href: customersRoutes.index() }],
};

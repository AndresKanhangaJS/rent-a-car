import { Head, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import BillingSettingsController from '@/actions/App/Modules/Billing/Http/Controllers/BillingSettingsController';
import { Field } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDate } from '@/lib/format';

type Issuer = {
    nif: string;
    name: string;
    address: string;
    city: string;
    province: string;
    country: string;
    vat_regime: string;
    software_name: string;
    software_version: string;
    certificate_number: string;
};

type Exemption = {
    id: number;
    code: string;
    tax_code: string;
    description: string;
    legal_basis: string;
    valid_from: string;
    valid_to: string | null;
    is_active: boolean;
};

type ExemptionForm = Omit<Exemption, 'id' | 'valid_to'> & {
    id: number | null;
    valid_to: string;
};

const issuerFields: { key: keyof Issuer; label: string; optional?: boolean }[] =
    [
        { key: 'nif', label: 'NIF' },
        { key: 'name', label: 'Firma' },
        { key: 'address', label: 'Morada da sede' },
        { key: 'city', label: 'Cidade' },
        { key: 'province', label: 'Província', optional: true },
        { key: 'country', label: 'País (código)' },
        { key: 'vat_regime', label: 'Regime de IVA' },
        { key: 'software_name', label: 'Nome do software' },
        { key: 'software_version', label: 'Versão do software' },
        {
            key: 'certificate_number',
            label: 'N.º de validação AGT',
            optional: true,
        },
    ];

/** Spec Facturação RF-01, RF-13: emitente e motivos de isenção (sede). */
export default function BillingSettings({
    issuer,
    exemptions,
    environment,
}: {
    issuer: Partial<Record<keyof Issuer, string | null>> | null;
    exemptions: Exemption[];
    environment: string;
}) {
    const [data, setData] = useState<Issuer>(() => {
        const base = Object.fromEntries(
            issuerFields.map((f) => [f.key, issuer?.[f.key] ?? '']),
        ) as Issuer;

        return { ...base, country: base.country || 'AO' };
    });
    const [exemption, setExemption] = useState<ExemptionForm | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const options = {
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onFinish: () => setProcessing(false),
        onError: setErrors,
    };

    const saveIssuer = () =>
        router.put(BillingSettingsController.saveIssuer().url, data, {
            ...options,
            onSuccess: () => setErrors({}),
        });

    const saveExemption = () => {
        if (exemption === null) {
            return;
        }

        const url =
            exemption.id === null
                ? BillingSettingsController.storeExemption().url
                : BillingSettingsController.updateExemption(exemption.id).url;
        const method = exemption.id === null ? 'post' : 'put';
        router[method](url, exemption, {
            ...options,
            onSuccess: () => {
                setErrors({});
                setExemption(null);
            },
        });
    };

    return (
        <>
            <Head title="Configuração da facturação" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Configuração da facturação"
                    description={`Dados do emitente e motivos de isenção. Ambiente: ${environment}.`}
                />

                <section className="rounded-xl border bg-card p-4 md:p-6">
                    <h2 className="mb-4 font-medium">Emitente</h2>
                    <p className="mb-4 text-sm text-muted-foreground">
                        Os documentos já emitidos guardam os dados do momento da
                        emissão; as alterações valem para os seguintes.
                    </p>
                    <div className="grid gap-4 md:grid-cols-2">
                        {issuerFields.map((f) => (
                            <Field
                                key={f.key}
                                label={f.label}
                                name={f.key}
                                optional={f.optional}
                                error={errors[f.key]}
                            >
                                <Input
                                    id={f.key}
                                    value={data[f.key]}
                                    onChange={(e) =>
                                        setData({
                                            ...data,
                                            [f.key]: e.target.value,
                                        })
                                    }
                                />
                            </Field>
                        ))}
                    </div>
                    <Button
                        className="mt-4"
                        onClick={saveIssuer}
                        disabled={processing}
                    >
                        Guardar emitente
                    </Button>
                </section>

                <section className="rounded-xl border bg-card">
                    <div className="flex items-center justify-between gap-4 p-4 md:px-6">
                        <div>
                            <h2 className="font-medium">Motivos de isenção</h2>
                            <p className="text-sm text-muted-foreground">
                                Para cada código de imposto de taxa 0 em Preços,
                                o código e o texto legal da AGT.
                            </p>
                        </div>
                        <Button
                            variant="outline"
                            onClick={() =>
                                setExemption({
                                    id: null,
                                    code: '',
                                    tax_code: '',
                                    description: '',
                                    legal_basis: '',
                                    valid_from: '',
                                    valid_to: '',
                                    is_active: true,
                                })
                            }
                        >
                            <Plus /> Novo motivo
                        </Button>
                    </div>
                    {exemptions.length === 0 ? (
                        <p className="px-4 pb-6 text-sm text-muted-foreground md:px-6">
                            Sem motivos de isenção.
                        </p>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Código</TableHead>
                                    <TableHead>Imposto</TableHead>
                                    <TableHead>Descrição</TableHead>
                                    <TableHead>Vigência</TableHead>
                                    <TableHead />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {exemptions.map((e) => (
                                    <TableRow key={e.id}>
                                        <TableCell className="font-mono text-sm">
                                            {e.code}
                                        </TableCell>
                                        <TableCell className="font-mono text-sm">
                                            {e.tax_code}
                                        </TableCell>
                                        <TableCell className="text-sm">
                                            {e.description}
                                            <div className="text-xs text-muted-foreground">
                                                {e.legal_basis}
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-sm">
                                            {formatDate(e.valid_from)} a{' '}
                                            {e.valid_to
                                                ? formatDate(e.valid_to)
                                                : 'sem fim'}
                                            {!e.is_active && (
                                                <div>
                                                    <StatusBadge tone="neutral">
                                                        Inactivo
                                                    </StatusBadge>
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    setExemption({
                                                        ...e,
                                                        valid_to:
                                                            e.valid_to ?? '',
                                                    })
                                                }
                                            >
                                                Editar
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </section>
            </div>

            <Dialog
                open={exemption !== null}
                onOpenChange={(o) => !o && setExemption(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Motivo de isenção</DialogTitle>
                    </DialogHeader>
                    {exemption && (
                        <div className="grid gap-4 md:grid-cols-2">
                            {(
                                [
                                    ['code', 'Código AGT'],
                                    ['tax_code', 'Código de imposto (Preços)'],
                                    ['description', 'Descrição'],
                                    ['legal_basis', 'Base legal'],
                                    ['valid_from', 'Desde'],
                                    ['valid_to', 'Até'],
                                ] as const
                            ).map(([key, label]) => (
                                <Field
                                    key={key}
                                    label={label}
                                    name={key}
                                    optional={key === 'valid_to'}
                                    error={errors[key]}
                                >
                                    <Input
                                        id={key}
                                        type={
                                            key.startsWith('valid_')
                                                ? 'date'
                                                : 'text'
                                        }
                                        value={exemption[key]}
                                        onChange={(e) =>
                                            setExemption({
                                                ...exemption,
                                                [key]: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                            ))}
                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="is_active"
                                    checked={exemption.is_active}
                                    onCheckedChange={(v) =>
                                        setExemption({
                                            ...exemption,
                                            is_active: v === true,
                                        })
                                    }
                                />
                                <Label htmlFor="is_active">Activo</Label>
                            </div>
                        </div>
                    )}
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setExemption(null)}
                        >
                            Voltar
                        </Button>
                        <Button onClick={saveExemption} disabled={processing}>
                            Guardar
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

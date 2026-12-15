import { Form, Head } from '@inertiajs/react';
import { Coins, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import CurrencyController from '@/actions/App/Modules/Pricing/Http/Controllers/CurrencyController';
import { ActiveCheckbox } from '@/components/active-checkbox';
import { PageHeader } from '@/components/page-header';
import { TextField } from '@/components/pricing/fields';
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
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import currenciesRoutes from '@/routes/pricing/currencies';

type Currency = {
    code: string;
    name: string;
    symbol: string;
    decimals: number;
    is_default: boolean;
    is_active: boolean;
};

export default function CurrenciesIndex({
    currencies,
    can,
}: {
    currencies: Currency[];
    can: { manage: boolean };
}) {
    const [editing, setEditing] = useState<Currency | 'new' | null>(null);
    const c = editing === 'new' ? null : editing;

    return (
        <>
            <Head title="Moedas" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Moedas"
                    description="AOA é a moeda padrão. Cada tarifário usa uma moeda; não há conversão automática."
                    actions={
                        can.manage && (
                            <Button onClick={() => setEditing('new')}>
                                <Plus /> Nova moeda
                            </Button>
                        )
                    }
                />

                <div className="rounded-xl border bg-card">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Moeda</TableHead>
                                <TableHead className="hidden sm:table-cell">
                                    Símbolo
                                </TableHead>
                                <TableHead className="hidden sm:table-cell">
                                    Casas decimais
                                </TableHead>
                                <TableHead>Estado</TableHead>
                                {can.manage && (
                                    <TableHead className="w-12">
                                        <span className="sr-only">Acções</span>
                                    </TableHead>
                                )}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {currencies.map((cur) => (
                                <TableRow key={cur.code}>
                                    <TableCell>
                                        <div className="flex items-center gap-2 font-medium">
                                            <Coins className="size-4 text-muted-foreground" />
                                            {cur.name} ({cur.code})
                                            {cur.is_default && (
                                                <StatusBadge tone="info">
                                                    Padrão
                                                </StatusBadge>
                                            )}
                                        </div>
                                    </TableCell>
                                    <TableCell className="hidden sm:table-cell">
                                        {cur.symbol}
                                    </TableCell>
                                    <TableCell className="hidden tabular-nums sm:table-cell">
                                        {cur.decimals}
                                    </TableCell>
                                    <TableCell>
                                        <StatusBadge
                                            tone={
                                                cur.is_active
                                                    ? 'success'
                                                    : 'neutral'
                                            }
                                        >
                                            {cur.is_active
                                                ? 'Activa'
                                                : 'Inactiva'}
                                        </StatusBadge>
                                    </TableCell>
                                    {can.manage && (
                                        <TableCell>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Editar ${cur.code}`}
                                                onClick={() => setEditing(cur)}
                                            >
                                                <Pencil />
                                            </Button>
                                        </TableCell>
                                    )}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            </div>

            {editing !== null && (
                <Dialog open onOpenChange={(open) => !open && setEditing(null)}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                {c ? `Editar ${c.code}` : 'Nova moeda'}
                            </DialogTitle>
                            <DialogDescription>
                                Código ISO 4217 (ex.: USD, EUR). Não pode ser
                                alterado.
                            </DialogDescription>
                        </DialogHeader>
                        <Form
                            {...(c
                                ? CurrencyController.update.form(c.code)
                                : CurrencyController.store.form())}
                            options={{ preserveScroll: true }}
                            onSuccess={() => setEditing(null)}
                            className="grid gap-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        {!c && (
                                            <TextField
                                                label="Código"
                                                name="code"
                                                error={errors.code}
                                                required
                                                maxLength={3}
                                                mono
                                            />
                                        )}
                                        <TextField
                                            label="Nome"
                                            name="name"
                                            error={errors.name}
                                            defaultValue={c?.name}
                                            required
                                            maxLength={60}
                                        />
                                        <TextField
                                            label="Símbolo"
                                            name="symbol"
                                            error={errors.symbol}
                                            defaultValue={c?.symbol}
                                            required
                                            maxLength={10}
                                        />
                                        {!c && (
                                            <TextField
                                                label="Casas decimais"
                                                name="decimals"
                                                type="number"
                                                error={errors.decimals}
                                                defaultValue={2}
                                                required
                                                hint="Não pode ser alterado depois."
                                            />
                                        )}
                                    </div>
                                    {!c?.is_default && (
                                        <ActiveCheckbox
                                            label="Activa"
                                            defaultChecked={
                                                c?.is_active ?? true
                                            }
                                        />
                                    )}
                                    {errors.is_active && (
                                        <p className="text-sm text-destructive">
                                            {errors.is_active}
                                        </p>
                                    )}
                                    <DialogFooter>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {processing && <Spinner />}
                                            Guardar
                                        </Button>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}

CurrenciesIndex.layout = {
    breadcrumbs: [{ title: 'Moedas', href: currenciesRoutes.index() }],
};

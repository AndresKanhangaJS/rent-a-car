import { Form, Head } from '@inertiajs/react';
import { Layers, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import CategoryController from '@/actions/App/Modules/Fleet/Http/Controllers/CategoryController';
import { ActiveCheckbox } from '@/components/active-checkbox';
import { EmptyState } from '@/components/data-table/empty-state';
import { ListToolbar } from '@/components/data-table/list-toolbar';
import { Pagination } from '@/components/data-table/pagination';
import { Field } from '@/components/form-field';
import { ImportDialog } from '@/components/import-dialog';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useListFilters } from '@/hooks/use-list-filters';
import categoriesRoutes from '@/routes/fleet/categories';
import type { ListFilters, Paginated } from '@/types';

type Category = {
    id: number;
    code: string;
    name: string;
    acriss_code: string | null;
    description: string | null;
    is_active: boolean;
    vehicles_count: number;
};

export default function CategoriesIndex({
    categories,
    filters: initialFilters,
}: {
    categories: Paginated<Category>;
    filters: ListFilters;
}) {
    const { filters, update, isLoading } = useListFilters(
        categoriesRoutes.index().url,
        initialFilters,
    );
    const [editing, setEditing] = useState<Category | 'new' | null>(null);

    return (
        <>
            <Head title="Categorias" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Categorias de viatura"
                    description="Código próprio e, opcionalmente, código ACRISS. Categorias com viaturas não se eliminam — desactivam-se."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <ImportDialog
                                type="fleet.categories"
                                label="Categorias"
                            />
                            <Button onClick={() => setEditing('new')}>
                                <Plus /> Nova categoria
                            </Button>
                        </div>
                    }
                />

                <div className="rounded-xl border bg-card">
                    <ListToolbar
                        search={filters.search}
                        onSearch={(search) => update({ search }, true)}
                        placeholder="Pesquisar por código ou nome"
                        isLoading={isLoading}
                    />
                    {categories.data.length === 0 ? (
                        <EmptyState
                            icon={Layers}
                            title="Sem categorias"
                            description="Crie as categorias da frota (ex.: Económico, SUV, Pick-up 4x4)."
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Código</TableHead>
                                    <TableHead>Nome</TableHead>
                                    <TableHead className="hidden md:table-cell">
                                        ACRISS
                                    </TableHead>
                                    <TableHead className="hidden sm:table-cell">
                                        Viaturas
                                    </TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead className="w-12">
                                        <span className="sr-only">Acções</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {categories.data.map((c) => (
                                    <TableRow key={c.id}>
                                        <TableCell className="font-mono text-xs font-medium">
                                            {c.code}
                                        </TableCell>
                                        <TableCell>
                                            <div className="font-medium">
                                                {c.name}
                                            </div>
                                            {c.description && (
                                                <div className="text-xs text-muted-foreground">
                                                    {c.description}
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell className="hidden font-mono text-xs md:table-cell">
                                            {c.acriss_code ?? '—'}
                                        </TableCell>
                                        <TableCell className="hidden tabular-nums sm:table-cell">
                                            {c.vehicles_count}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                tone={
                                                    c.is_active
                                                        ? 'success'
                                                        : 'neutral'
                                                }
                                            >
                                                {c.is_active
                                                    ? 'Activa'
                                                    : 'Inactiva'}
                                            </StatusBadge>
                                        </TableCell>
                                        <TableCell>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Editar ${c.name}`}
                                                onClick={() => setEditing(c)}
                                            >
                                                <Pencil />
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                    <Pagination data={categories} />
                </div>
            </div>

            {editing !== null && (
                <CategoryDialog
                    category={editing === 'new' ? null : editing}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function CategoryDialog({
    category,
    onClose,
}: {
    category: Category | null;
    onClose: () => void;
}) {
    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {category
                            ? `Editar ${category.name}`
                            : 'Nova categoria'}
                    </DialogTitle>
                </DialogHeader>
                <Form
                    {...(category
                        ? CategoryController.update.form(category.id)
                        : CategoryController.store.form())}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-4 sm:grid-cols-2">
                                {!category && (
                                    <Field
                                        label="Código"
                                        name="code"
                                        error={errors.code}
                                        hint="Não pode ser alterado depois."
                                    >
                                        <Input
                                            id="code"
                                            name="code"
                                            required
                                            maxLength={20}
                                            className="font-mono uppercase"
                                        />
                                    </Field>
                                )}
                                <Field
                                    label="Nome"
                                    name="name"
                                    error={errors.name}
                                    className={category ? 'sm:col-span-2' : ''}
                                >
                                    <Input
                                        id="name"
                                        name="name"
                                        required
                                        maxLength={120}
                                        defaultValue={category?.name}
                                    />
                                </Field>
                                <Field
                                    label="Código ACRISS"
                                    name="acriss_code"
                                    error={errors.acriss_code}
                                    optional
                                    hint="4 letras, ex.: ECMR."
                                >
                                    <Input
                                        id="acriss_code"
                                        name="acriss_code"
                                        maxLength={4}
                                        className="font-mono uppercase"
                                        defaultValue={
                                            category?.acriss_code ?? ''
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Descrição"
                                    name="description"
                                    error={errors.description}
                                    optional
                                >
                                    <Input
                                        id="description"
                                        name="description"
                                        maxLength={500}
                                        defaultValue={
                                            category?.description ?? ''
                                        }
                                    />
                                </Field>
                            </div>
                            <ActiveCheckbox
                                label="Activa"
                                defaultChecked={category?.is_active ?? true}
                                hint="Categorias inactivas não aceitam novas viaturas."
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

CategoriesIndex.layout = {
    breadcrumbs: [{ title: 'Categorias', href: categoriesRoutes.index() }],
};

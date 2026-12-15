import { Form, Head } from '@inertiajs/react';
import { Pencil, Plus, Tags } from 'lucide-react';
import { useState } from 'react';
import MakeController from '@/actions/App/Modules/Fleet/Http/Controllers/MakeController';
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
import { useListFilters } from '@/hooks/use-list-filters';
import makesRoutes from '@/routes/fleet/makes';
import type { ListFilters, Paginated } from '@/types';

type Model = { id: number; name: string; is_active: boolean };
type Make = { id: number; name: string; is_active: boolean; models: Model[] };

type Editing =
    | { kind: 'make'; make: Make | null }
    | { kind: 'model'; make: Make; model: Model | null };

export default function MakesIndex({
    makes,
    filters: initialFilters,
}: {
    makes: Paginated<Make>;
    filters: ListFilters;
}) {
    const { filters, update, isLoading } = useListFilters(
        makesRoutes.index().url,
        initialFilters,
    );
    const [editing, setEditing] = useState<Editing | null>(null);

    return (
        <>
            <Head title="Marcas e modelos" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Marcas e modelos"
                    description="Catálogo controlado usado no registo de viaturas."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <ImportDialog
                                type="fleet.catalog"
                                label="Marcas e modelos"
                            />
                            <Button
                                onClick={() =>
                                    setEditing({ kind: 'make', make: null })
                                }
                            >
                                <Plus /> Nova marca
                            </Button>
                        </div>
                    }
                />

                <div className="rounded-xl border bg-card">
                    <ListToolbar
                        search={filters.search}
                        onSearch={(search) => update({ search }, true)}
                        placeholder="Pesquisar marca"
                        isLoading={isLoading}
                    />
                    {makes.data.length === 0 ? (
                        <EmptyState
                            icon={Tags}
                            title="Sem marcas"
                            description="Crie marcas e modelos, ou importe-os de um ficheiro."
                        />
                    ) : (
                        <ul className="divide-y">
                            {makes.data.map((make) => (
                                <li key={make.id} className="grid gap-3 p-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex items-center gap-2">
                                            <span className="font-medium">
                                                {make.name}
                                            </span>
                                            {!make.is_active && (
                                                <StatusBadge tone="neutral">
                                                    Inactiva
                                                </StatusBadge>
                                            )}
                                        </div>
                                        <div className="flex gap-2">
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    setEditing({
                                                        kind: 'model',
                                                        make,
                                                        model: null,
                                                    })
                                                }
                                            >
                                                <Plus /> Modelo
                                            </Button>
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                aria-label={`Editar ${make.name}`}
                                                onClick={() =>
                                                    setEditing({
                                                        kind: 'make',
                                                        make,
                                                    })
                                                }
                                            >
                                                <Pencil />
                                            </Button>
                                        </div>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        {make.models.length === 0 && (
                                            <span className="text-sm text-muted-foreground">
                                                Sem modelos.
                                            </span>
                                        )}
                                        {make.models.map((model) => (
                                            <button
                                                key={model.id}
                                                type="button"
                                                onClick={() =>
                                                    setEditing({
                                                        kind: 'model',
                                                        make,
                                                        model,
                                                    })
                                                }
                                                className={`rounded-full border px-3 py-1 text-sm hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${model.is_active ? '' : 'text-muted-foreground line-through'}`}
                                            >
                                                {model.name}
                                            </button>
                                        ))}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                    <Pagination data={makes} />
                </div>
            </div>

            {editing && (
                <CatalogDialog
                    editing={editing}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function CatalogDialog({
    editing,
    onClose,
}: {
    editing: Editing;
    onClose: () => void;
}) {
    const isMake = editing.kind === 'make';
    const current = isMake ? editing.make : editing.model;
    const action = isMake
        ? editing.make
            ? MakeController.update.form(editing.make.id)
            : MakeController.store.form()
        : editing.model
          ? MakeController.updateModel.form(editing.model.id)
          : MakeController.storeModel.form(editing.make.id);
    const title = isMake
        ? editing.make
            ? `Editar marca ${editing.make.name}`
            : 'Nova marca'
        : editing.model
          ? `Editar modelo ${editing.make.name} ${editing.model.name}`
          : `Novo modelo ${editing.make.name}`;

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                </DialogHeader>
                <Form
                    {...action}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <Field
                                label={isMake ? 'Marca' : 'Modelo'}
                                name="name"
                                error={errors.name}
                            >
                                <Input
                                    id="name"
                                    name="name"
                                    required
                                    maxLength={80}
                                    defaultValue={current?.name}
                                />
                            </Field>
                            <ActiveCheckbox
                                label={isMake ? 'Activa' : 'Activo'}
                                defaultChecked={current?.is_active ?? true}
                                hint="Inactivos deixam de aparecer no registo de viaturas."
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

MakesIndex.layout = {
    breadcrumbs: [{ title: 'Marcas e modelos', href: makesRoutes.index() }],
};

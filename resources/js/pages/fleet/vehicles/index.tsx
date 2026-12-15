import { Head, Link } from '@inertiajs/react';
import { Car, Plus } from 'lucide-react';
import { EmptyState } from '@/components/data-table/empty-state';
import { FilterSelect } from '@/components/data-table/filter-select';
import { ListToolbar } from '@/components/data-table/list-toolbar';
import { Pagination } from '@/components/data-table/pagination';
import { SortableHeader } from '@/components/data-table/sortable-header';
import { ImportDialog } from '@/components/import-dialog';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useListFilters } from '@/hooks/use-list-filters';
import { formatKm } from '@/lib/format';
import vehiclesRoutes from '@/routes/fleet/vehicles';
import type { ListFilters, Option, Paginated } from '@/types';
import type { Vehicle } from '../types';

type Filters = ListFilters & {
    branch: string;
    category: string;
    status: string;
    fuel: string;
};

export default function VehiclesIndex({
    vehicles,
    filters: initialFilters,
    options,
    can,
}: {
    vehicles: Paginated<Vehicle>;
    filters: Filters;
    options: {
        branches: Option[];
        categories: Option[];
        statuses: Option[];
        fuels: Option[];
    };
    can: { create: boolean; import: boolean };
}) {
    const { filters, update, sortBy, isLoading } = useListFilters(
        vehiclesRoutes.index().url,
        initialFilters,
    );
    const sort = {
        sort: filters.sort,
        direction: filters.direction,
        onSort: sortBy,
    };
    const hasFilters =
        filters.search !== '' ||
        filters.category !== '' ||
        filters.status !== '' ||
        filters.fuel !== '';

    return (
        <>
            <Head title="Viaturas" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Viaturas"
                    description="Frota por delegação, categoria e estado."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {can.import && (
                                <ImportDialog
                                    type="fleet.vehicles"
                                    label="Viaturas"
                                />
                            )}
                            {can.create && (
                                <Button asChild>
                                    <Link href={vehiclesRoutes.create()}>
                                        <Plus /> Nova viatura
                                    </Link>
                                </Button>
                            )}
                        </div>
                    }
                />

                <div className="rounded-xl border bg-card">
                    <ListToolbar
                        search={filters.search}
                        onSearch={(search) => update({ search }, true)}
                        placeholder="Matrícula, VIN, marca ou modelo"
                        isLoading={isLoading}
                    >
                        {options.branches.length > 1 && (
                            <FilterSelect
                                label="Delegação"
                                allLabel="Todas as delegações"
                                value={filters.branch}
                                options={options.branches}
                                onChange={(branch) => update({ branch })}
                            />
                        )}
                        <FilterSelect
                            label="Categoria"
                            allLabel="Todas as categorias"
                            value={filters.category}
                            options={options.categories}
                            onChange={(category) => update({ category })}
                        />
                        <FilterSelect
                            label="Estado"
                            allLabel="Todos os estados"
                            value={filters.status}
                            options={options.statuses}
                            onChange={(status) => update({ status })}
                        />
                        <FilterSelect
                            label="Combustível"
                            allLabel="Todos os combustíveis"
                            value={filters.fuel}
                            options={options.fuels}
                            onChange={(fuel) => update({ fuel })}
                        />
                    </ListToolbar>

                    {vehicles.data.length === 0 ? (
                        <EmptyState
                            icon={hasFilters ? undefined : Car}
                            title={
                                hasFilters
                                    ? 'Nenhuma viatura encontrada'
                                    : 'Ainda não existem viaturas'
                            }
                            description={
                                hasFilters
                                    ? 'Ajuste a pesquisa ou os filtros.'
                                    : 'Registe uma viatura ou importe a frota a partir de um ficheiro.'
                            }
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <SortableHeader
                                        column="plate"
                                        label="Matrícula"
                                        {...sort}
                                    />
                                    <TableHead>Viatura</TableHead>
                                    <TableHead className="hidden md:table-cell">
                                        Categoria
                                    </TableHead>
                                    <TableHead className="hidden lg:table-cell">
                                        Delegação
                                    </TableHead>
                                    <SortableHeader
                                        column="odometer_km"
                                        label="Km"
                                        className="hidden text-right sm:table-cell"
                                        {...sort}
                                    />
                                    <TableHead>Estado</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {vehicles.data.map((vehicle) => (
                                    <TableRow key={vehicle.id}>
                                        <TableCell className="font-mono text-xs font-medium">
                                            <Link
                                                href={vehiclesRoutes.show(
                                                    vehicle.id,
                                                )}
                                                className="underline-offset-4 hover:underline"
                                            >
                                                {vehicle.plate}
                                            </Link>
                                            {vehicle.plate_country !== 'AO' && (
                                                <span className="ml-1 text-muted-foreground">
                                                    {vehicle.plate_country}
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <div className="font-medium">
                                                {vehicle.model?.make}{' '}
                                                {vehicle.model?.name}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {vehicle.year},{' '}
                                                {vehicle.fuel_type_label.toLowerCase()}
                                                ,{' '}
                                                {vehicle.transmission_label.toLowerCase()}
                                            </div>
                                        </TableCell>
                                        <TableCell className="hidden md:table-cell">
                                            {vehicle.category?.name}
                                        </TableCell>
                                        <TableCell className="hidden lg:table-cell">
                                            {vehicle.branch?.name}
                                        </TableCell>
                                        <TableCell className="hidden text-right tabular-nums sm:table-cell">
                                            {formatKm(vehicle.odometer_km)}
                                        </TableCell>
                                        <TableCell>
                                            {vehicle.status && (
                                                <StatusBadge
                                                    tone={vehicle.status.colour}
                                                >
                                                    {vehicle.status.name}
                                                </StatusBadge>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}

                    <Pagination data={vehicles} />
                </div>
            </div>
        </>
    );
}

VehiclesIndex.layout = {
    breadcrumbs: [{ title: 'Viaturas', href: vehiclesRoutes.index() }],
};

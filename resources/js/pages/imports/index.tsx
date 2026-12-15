import { Head, Link } from '@inertiajs/react';
import { FileUp } from 'lucide-react';
import { EmptyState } from '@/components/data-table/empty-state';
import { Pagination } from '@/components/data-table/pagination';
import { ImportDialog } from '@/components/import-dialog';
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
import { formatDateTime } from '@/lib/format';
import importsRoutes from '@/routes/imports';
import type { Option, Paginated } from '@/types';
import { importStatus } from './types';
import type { ImportRecord } from './types';

export default function ImportsIndex({
    imports,
    types,
}: {
    imports: Paginated<ImportRecord>;
    types: Option[];
}) {
    return (
        <>
            <Head title="Importações" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Importações"
                    description="Carregue ficheiros .xlsx ou .csv. Cada ficheiro é importado por inteiro ou não é importado."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {types.map((t) => (
                                <ImportDialog
                                    key={t.value}
                                    type={t.value}
                                    label={t.label}
                                    triggerLabel={t.label}
                                />
                            ))}
                        </div>
                    }
                />

                <div className="rounded-xl border bg-card">
                    {imports.data.length === 0 ? (
                        <EmptyState
                            icon={FileUp}
                            title="Ainda não fez importações"
                            description="Escolha o tipo acima, descarregue o modelo e carregue o ficheiro."
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Ficheiro</TableHead>
                                    <TableHead>Tipo</TableHead>
                                    <TableHead className="hidden md:table-cell">
                                        Linhas
                                    </TableHead>
                                    <TableHead className="hidden md:table-cell">
                                        Data
                                    </TableHead>
                                    <TableHead>Estado</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {imports.data.map((i) => (
                                    <TableRow key={i.id}>
                                        <TableCell>
                                            <Link
                                                href={importsRoutes.show(i.id)}
                                                className="font-medium underline-offset-4 hover:underline"
                                            >
                                                {i.original_name}
                                            </Link>
                                        </TableCell>
                                        <TableCell>{i.type_label}</TableCell>
                                        <TableCell className="hidden tabular-nums md:table-cell">
                                            {i.status === 'completed'
                                                ? `${i.rows_imported} importadas`
                                                : i.rows_total}
                                        </TableCell>
                                        <TableCell className="hidden text-sm md:table-cell">
                                            {formatDateTime(i.created_at)}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                tone={
                                                    importStatus[i.status].tone
                                                }
                                            >
                                                {importStatus[i.status].label}
                                            </StatusBadge>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                    <Pagination data={imports} />
                </div>
            </div>
        </>
    );
}

ImportsIndex.layout = {
    breadcrumbs: [{ title: 'Importações', href: importsRoutes.index() }],
};

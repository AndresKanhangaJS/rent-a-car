import { Head, usePoll } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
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
import { importStatus } from './types';
import type { ImportRecord } from './types';

type ImportError = { line: number; column: string; message: string };

export default function ImportShow({
    import: record,
}: {
    import: ImportRecord & { errors: ImportError[] };
}) {
    const running =
        record.status === 'pending' || record.status === 'processing';

    // Actualiza o estado enquanto o ficheiro é validado na fila.
    usePoll(2000, { only: ['import'] }, { autoStart: running });

    return (
        <>
            <Head title={`Importação · ${record.original_name}`} />

            <div className="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={record.original_name}
                    description={`${record.type_label} · carregado em ${formatDateTime(record.created_at)}`}
                    actions={
                        <StatusBadge tone={importStatus[record.status].tone}>
                            {importStatus[record.status].label}
                        </StatusBadge>
                    }
                />

                <section className="rounded-xl border bg-card p-4 md:p-6">
                    {running && (
                        <p className="flex items-center gap-2 text-sm text-muted-foreground">
                            <Spinner /> A validar o ficheiro. Esta página
                            actualiza-se sozinha.
                        </p>
                    )}

                    {record.status === 'completed' && (
                        <p className="text-sm">
                            <strong>{record.rows_imported}</strong> registo(s)
                            importado(s) com sucesso.
                        </p>
                    )}

                    {record.status === 'failed' && (
                        <div className="grid gap-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="text-sm">
                                    Nada foi importado. Corrija{' '}
                                    {record.errors_count === 1
                                        ? 'o erro'
                                        : `os ${record.errors_count} erros`}{' '}
                                    e carregue o ficheiro novamente.
                                </p>
                                {record.errors.length > 0 && (
                                    <Button variant="outline" size="sm" asChild>
                                        <a
                                            href={
                                                importsRoutes.errors(record.id)
                                                    .url
                                            }
                                        >
                                            <Download /> Descarregar relatório
                                        </a>
                                    </Button>
                                )}
                            </div>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead className="w-20">
                                            Linha
                                        </TableHead>
                                        <TableHead>Coluna</TableHead>
                                        <TableHead>Erro</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {record.errors.map((e, index) => (
                                        <TableRow key={index}>
                                            <TableCell className="tabular-nums">
                                                {e.line || '—'}
                                            </TableCell>
                                            <TableCell>
                                                {e.column || '—'}
                                            </TableCell>
                                            <TableCell>{e.message}</TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}

ImportShow.layout = {
    breadcrumbs: [{ title: 'Importações', href: importsRoutes.index() }],
};

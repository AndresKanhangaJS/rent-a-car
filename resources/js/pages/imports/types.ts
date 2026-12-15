export type ImportStatus = 'pending' | 'processing' | 'failed' | 'completed';

export type ImportRecord = {
    id: number;
    type: string;
    type_label: string;
    status: ImportStatus;
    original_name: string;
    rows_total: number;
    rows_imported: number;
    errors_count: number;
    created_at: string | null;
    finished_at: string | null;
};

export const importStatus: Record<
    ImportStatus,
    { label: string; tone: 'warning' | 'info' | 'danger' | 'success' }
> = {
    pending: { label: 'Em fila', tone: 'warning' },
    processing: { label: 'A validar', tone: 'info' },
    failed: { label: 'Com erros', tone: 'danger' },
    completed: { label: 'Concluída', tone: 'success' },
};

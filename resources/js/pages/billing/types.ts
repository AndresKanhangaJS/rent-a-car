import type { Tone } from '@/components/status-badge';

export type DocumentRow = {
    id: number;
    document_no: string;
    type: 'FT' | 'RC' | 'NC';
    type_label: string;
    status: 'issued' | 'cancelled';
    status_label: string;
    agt_status:
        | 'not_applicable'
        | 'not_sent'
        | 'sent'
        | 'valid'
        | 'valid_with_penalty'
        | 'rejected';
    agt_label: string;
    issued_at: string;
    customer: string;
    source_reference: string | null;
    gross_total: number;
    currency: string;
    environment: 'homologation' | 'production';
};

export const agtTone: Record<DocumentRow['agt_status'], Tone> = {
    not_applicable: 'neutral',
    not_sent: 'warning',
    sent: 'info',
    valid: 'success',
    valid_with_penalty: 'warning',
    rejected: 'danger',
};

export const typeTone: Record<DocumentRow['type'], Tone> = {
    FT: 'info',
    RC: 'success',
    NC: 'warning',
};

/** Pontos base → «14 %». */
export function rate(bp: number): string {
    return `${new Intl.NumberFormat('pt-AO', { maximumFractionDigits: 2 }).format(bp / 100)} %`;
}

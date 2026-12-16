import type { Tone } from '@/components/status-badge';
import type { Option } from '@/types';

export type ContractStatus =
    | 'open'
    | 'active'
    | 'returned'
    | 'closed'
    | 'cancelled';

export const statusTone: Record<ContractStatus, Tone> = {
    open: 'warning',
    active: 'info',
    returned: 'warning',
    closed: 'success',
    cancelled: 'neutral',
};

export type DamageOptions = {
    zones: Option[];
    types: Option[];
    severities: Option[];
};

export type SettlementLine = {
    type: string;
    description: string;
    net: number;
    tax: number;
    gross: number;
    tax_rate_bp: number;
};

export type Settlement = {
    currency: string;
    lines: SettlementLine[];
    late: { minutes: number; days: number; hours: number };
    km: { driven: number; included: number | null; excess: number };
    subtotal: number;
    tax_total: number;
    total: number;
};

/** Data/hora actual em Luanda, no formato de `datetime-local`. */
export function nowLocal(): string {
    const parts = new Intl.DateTimeFormat('sv-SE', {
        timeZone: 'Africa/Luanda',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date());

    return parts.replace(' ', 'T');
}

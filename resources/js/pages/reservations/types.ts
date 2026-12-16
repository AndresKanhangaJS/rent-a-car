import type { Tone } from '@/components/status-badge';

export type ReservationStatus =
    | 'pending'
    | 'confirmed'
    | 'cancelled'
    | 'no_show'
    | 'converted';

export const statusTone: Record<ReservationStatus, Tone> = {
    pending: 'warning',
    confirmed: 'success',
    cancelled: 'neutral',
    no_show: 'danger',
    converted: 'info',
};

export type QuoteLine = {
    type: 'rental' | 'extra' | 'discount';
    description: string;
    net: number;
    tax: number;
    gross: number;
    tax_rate_bp: number;
};

export type Quote = {
    currency: string;
    rate_plan: { code: string; name: string };
    agreement: { code: string } | null;
    lines: QuoteLine[];
    subtotal: number;
    tax_total: number;
    total: number;
    deposit: number;
    mileage: {
        unlimited: boolean;
        included_km: number | null;
        extra_km_amount: number;
    };
};

export type Eligibility = {
    eligible: boolean;
    reasons: string[];
    warnings: string[];
};

/** Lê o cookie XSRF para pedidos JSON (fetch). */
export const csrf = () =>
    decodeURIComponent(
        document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
    );

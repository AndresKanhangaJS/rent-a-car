export type RatePlan = {
    id: number;
    branch_id: number;
    code: string;
    name: string;
    currency: string;
    prices_include_tax: boolean;
    tax_code: string;
    valid_from: string;
    valid_to: string | null;
    min_hours: number | null;
    max_hours: number | null;
    is_active: boolean;
    notes: string | null;
    items_count?: number;
    decimals?: number;
};

export type Band = {
    unit: 'hour' | 'day' | 'week' | 'month';
    unit_label?: string;
    from_hours: number;
    to_hours: number | null;
    amount: number;
};

export type PriceItem = {
    id: number;
    target_type: 'category' | 'model' | 'vehicle';
    target_type_label: string;
    target_id: number;
    target_label: string;
    season_id: number | null;
    season: string | null;
    km_included_per_day: number | null;
    extra_km_amount: number;
    deposit_amount: number;
    bands: Band[];
};

/** Horas → «3 d», «2 sem.», «36 h». */
export function hoursLabel(hours: number | null): string {
    if (hours === null) {
        return '∞';
    }
    if (hours > 0 && hours % 720 === 0) {
        return `${hours / 720} ${hours === 720 ? 'mês' : 'meses'}`;
    }
    if (hours > 0 && hours % 168 === 0) {
        return `${hours / 168} sem.`;
    }
    if (hours > 0 && hours % 24 === 0) {
        return `${hours / 24} d`;
    }

    return `${hours} h`;
}

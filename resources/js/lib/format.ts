const dateTime = new Intl.DateTimeFormat('pt-AO', {
    dateStyle: 'short',
    timeStyle: 'short',
    timeZone: 'Africa/Luanda',
});

const date = new Intl.DateTimeFormat('pt-AO', {
    dateStyle: 'short',
    timeZone: 'Africa/Luanda',
});

const integer = new Intl.NumberFormat('pt-AO', { maximumFractionDigits: 0 });

/** Datas sem hora (YYYY-MM-DD), apresentadas sem conversão de fuso. */
export function formatDate(value: string | null | undefined): string {
    return value ? date.format(new Date(`${value}T12:00:00Z`)) : '-';
}

export function formatKm(km: number | null | undefined): string {
    return km === null || km === undefined ? '-' : `${integer.format(km)} km`;
}

/** Datas chegam em UTC (ISO 8601) e são apresentadas na hora de Luanda. */
export function formatDateTime(iso: string | null | undefined): string {
    return iso ? dateTime.format(new Date(iso)) : '-';
}

/** Dinheiro em unidades mínimas (cêntimos, ADR 006) → «12 500,00 AOA». */
export function formatMoney(
    minor: number | null | undefined,
    currency = 'AOA',
    decimals = 2,
): string {
    if (minor === null || minor === undefined) {
        return '-';
    }

    return `${new Intl.NumberFormat('pt-AO', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    }).format(minor / 10 ** decimals)} ${currency}`;
}

/** Unidades mínimas → texto editável no formulário («12500,00»). */
export function moneyInput(
    minor: number | null | undefined,
    decimals = 2,
): string {
    if (minor === null || minor === undefined) {
        return '';
    }

    return (minor / 10 ** decimals).toFixed(decimals).replace('.', ',');
}

/** Pontos base → «20 %» / «-7,5 %». */
export function formatPercent(bp: number | null | undefined): string {
    if (bp === null || bp === undefined) {
        return '-';
    }

    return `${new Intl.NumberFormat('pt-AO', { maximumFractionDigits: 2 }).format(bp / 100)} %`;
}

/** Pontos base → texto editável («20» / «7,5»). */
export function percentInput(bp: number | null | undefined): string {
    return bp === null || bp === undefined
        ? ''
        : String(bp / 100).replace('.', ',');
}

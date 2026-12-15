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

/** Datas sem hora (YYYY-MM-DD) — apresentadas sem conversão de fuso. */
export function formatDate(value: string | null | undefined): string {
    return value ? date.format(new Date(`${value}T12:00:00Z`)) : '—';
}

export function formatKm(km: number | null | undefined): string {
    return km === null || km === undefined ? '—' : `${integer.format(km)} km`;
}

/** Datas chegam em UTC (ISO 8601) e são apresentadas na hora de Luanda. */
export function formatDateTime(iso: string | null | undefined): string {
    return iso ? dateTime.format(new Date(iso)) : '—';
}

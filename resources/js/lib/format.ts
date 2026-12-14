const dateTime = new Intl.DateTimeFormat('pt-AO', {
    dateStyle: 'short',
    timeStyle: 'short',
    timeZone: 'Africa/Luanda',
});

/** Datas chegam em UTC (ISO 8601) e são apresentadas na hora de Luanda. */
export function formatDateTime(iso: string | null | undefined): string {
    return iso ? dateTime.format(new Date(iso)) : '—';
}

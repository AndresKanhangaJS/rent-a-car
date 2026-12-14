import { usePage } from '@inertiajs/react';

/** Verifica permissões para mostrar/esconder elementos de UI. Nunca substitui a autorização do servidor. */
export function useCan(): (permission: string) => boolean {
    const { auth } = usePage().props;

    return (permission: string) => auth.permissions.includes(permission);
}

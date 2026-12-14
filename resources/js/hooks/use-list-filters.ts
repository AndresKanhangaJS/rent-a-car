import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

type FilterValue = string | number | null | undefined;

/**
 * Estado de filtros de uma listagem sincronizado com a query string (pesquisa com debounce,
 * mudança de filtro volta à página 1). Os parâmetros são sempre validados no servidor.
 */
export function useListFilters<T extends Record<string, FilterValue>>(
    url: string,
    initial: T,
) {
    const [filters, setFilters] = useState<T>(initial);
    const [isLoading, setIsLoading] = useState(false);
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

    const visit = useCallback(
        (next: T) => {
            const query = Object.fromEntries(
                Object.entries(next).filter(
                    ([, value]) =>
                        value !== '' && value !== null && value !== undefined,
                ),
            );

            router.get(url, query, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setIsLoading(true),
                onFinish: () => setIsLoading(false),
            });
        },
        [url],
    );

    useEffect(
        () => () => {
            if (timer.current) {
                clearTimeout(timer.current);
            }
        },
        [],
    );

    const update = useCallback(
        (changes: Partial<T>, debounce = false) => {
            setFilters((current) => {
                const next = { ...current, ...changes, page: undefined } as T;

                if (timer.current) {
                    clearTimeout(timer.current);
                }

                if (debounce) {
                    timer.current = setTimeout(() => visit(next), 350);
                } else {
                    visit(next);
                }

                return next;
            });
        },
        [visit],
    );

    const sortBy = useCallback(
        (column: string) => {
            const direction =
                filters.sort === column && filters.direction === 'asc'
                    ? 'desc'
                    : 'asc';
            update({ sort: column, direction } as unknown as Partial<T>);
        },
        [filters.sort, filters.direction, update],
    );

    return { filters, update, sortBy, isLoading };
}

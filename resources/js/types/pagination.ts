/**
 * Formato de `JsonResource::collection($paginator)` do Laravel.
 * Com `simplePaginate()` (tabelas muito grandes) não há `total`/`last_page`.
 */
export type Paginated<T> = {
    data: T[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        from: number | null;
        last_page?: number;
        path: string;
        per_page: number;
        to: number | null;
        total?: number;
        links?: { url: string | null; label: string; active: boolean }[];
    };
};

export type ListFilters = {
    search: string;
    sort: string;
    direction: 'asc' | 'desc';
    per_page: number;
};

export type Option = { value: string; label: string };

export type BranchSummary = { id: number; code: string; name: string };

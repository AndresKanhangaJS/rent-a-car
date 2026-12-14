import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

export function Pagination<T>({ data }: { data: Paginated<T> }) {
    const { meta, links } = data;

    const isEmpty = meta.total === 0 || (meta.from === null && !links.prev);

    if (isEmpty) {
        return null;
    }

    return (
        <nav
            aria-label="Paginação"
            className="flex flex-col items-center justify-between gap-3 border-t px-3 py-3 text-sm sm:flex-row"
        >
            <p className="text-muted-foreground">
                {meta.from}–{meta.to}
                {meta.total !== undefined && (
                    <> de {meta.total.toLocaleString('pt-AO')}</>
                )}
            </p>
            <div className="flex items-center gap-2">
                <PageLink href={links.prev} label="Página anterior">
                    <ChevronLeft className="size-4" />
                </PageLink>
                <span className="min-w-20 text-center text-muted-foreground tabular-nums">
                    {meta.last_page !== undefined
                        ? `${meta.current_page} / ${meta.last_page}`
                        : `Página ${meta.current_page}`}
                </span>
                <PageLink href={links.next} label="Página seguinte">
                    <ChevronRight className="size-4" />
                </PageLink>
            </div>
        </nav>
    );
}

function PageLink({
    href,
    label,
    children,
}: {
    href: string | null;
    label: string;
    children: React.ReactNode;
}) {
    if (!href) {
        return (
            <Button variant="outline" size="icon" disabled aria-label={label}>
                {children}
            </Button>
        );
    }

    return (
        <Button variant="outline" size="icon" asChild>
            <Link href={href} preserveScroll preserveState aria-label={label}>
                {children}
            </Link>
        </Button>
    );
}

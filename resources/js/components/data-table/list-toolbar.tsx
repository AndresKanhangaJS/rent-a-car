import { Search } from 'lucide-react';
import type { ReactNode } from 'react';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';

export function ListToolbar({
    search,
    onSearch,
    placeholder = 'Pesquisar…',
    isLoading = false,
    children,
}: {
    search: string;
    onSearch: (value: string) => void;
    placeholder?: string;
    isLoading?: boolean;
    children?: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-2 border-b p-3 md:flex-row md:items-center">
            <div className="relative md:max-w-xs md:flex-1">
                <Search
                    className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden
                />
                <Input
                    type="search"
                    value={search}
                    onChange={(e) => onSearch(e.target.value)}
                    placeholder={placeholder}
                    aria-label={placeholder}
                    className="pl-8"
                />
            </div>
            <div className="flex flex-wrap items-center gap-2">{children}</div>
            {isLoading && (
                <Spinner
                    className="ml-auto hidden md:block"
                    aria-label="A carregar"
                />
            )}
        </div>
    );
}

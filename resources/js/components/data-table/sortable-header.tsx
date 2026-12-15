import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import { TableHead } from '@/components/ui/table';
import { cn } from '@/lib/utils';

export function SortableHeader({
    column,
    label,
    sort,
    direction,
    onSort,
    className,
}: {
    column: string;
    label: string;
    sort: string;
    direction: 'asc' | 'desc';
    onSort: (column: string) => void;
    className?: string;
}) {
    const active = sort === column;
    const Icon = !active
        ? ArrowUpDown
        : direction === 'asc'
          ? ArrowUp
          : ArrowDown;

    return (
        <TableHead
            className={className}
            aria-sort={
                active
                    ? direction === 'asc'
                        ? 'ascending'
                        : 'descending'
                    : 'none'
            }
        >
            <button
                type="button"
                onClick={() => onSort(column)}
                className="inline-flex items-center gap-1 rounded-sm uppercase hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            >
                {label}
                <Icon
                    className={cn('size-3.5', !active && 'opacity-40')}
                    aria-hidden
                />
            </button>
        </TableHead>
    );
}

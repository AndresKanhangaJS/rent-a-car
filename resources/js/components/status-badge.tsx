import { cn } from '@/lib/utils';

export type Tone = 'success' | 'warning' | 'neutral' | 'danger' | 'info';

const tones: Record<Tone, string> = {
    success: 'bg-success/12 text-success ring-success/25',
    warning:
        'bg-warning/15 text-warning-foreground ring-warning/35 dark:text-warning',
    neutral: 'bg-muted text-muted-foreground ring-border',
    danger: 'bg-destructive/10 text-destructive ring-destructive/25',
    info: 'bg-primary/10 text-primary ring-primary/25',
};

export function StatusBadge({
    tone,
    children,
    className,
}: {
    tone: Tone;
    children: React.ReactNode;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap ring-1 ring-inset',
                tones[tone],
                className,
            )}
        >
            <span aria-hidden className="size-1.5 rounded-full bg-current" />
            {children}
        </span>
    );
}

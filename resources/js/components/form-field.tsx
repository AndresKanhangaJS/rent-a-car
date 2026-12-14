import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

/** Campo de formulário padrão: label, controlo, ajuda e erro de validação do servidor. */
export function Field({
    label,
    name,
    error,
    hint,
    optional = false,
    className,
    children,
}: {
    label: string;
    name: string;
    error?: string;
    hint?: string;
    optional?: boolean;
    className?: string;
    children: React.ReactNode;
}) {
    return (
        <div className={cn('grid content-start gap-2', className)}>
            <Label htmlFor={name}>
                {label}
                {optional && (
                    <span className="font-normal text-muted-foreground">
                        {' '}
                        (opcional)
                    </span>
                )}
            </Label>
            {children}
            {hint && !error && (
                <p className="text-xs text-muted-foreground">{hint}</p>
            )}
            <InputError message={error} />
        </div>
    );
}

import { useState } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

/** Booleano de formulário: submete sempre 1/0 (um checkbox desmarcado não seria enviado). */
export function ActiveCheckbox({
    defaultChecked,
    hint,
    name = 'is_active',
    label = 'Activo',
}: {
    defaultChecked: boolean;
    hint?: string;
    name?: string;
    label?: string;
}) {
    const [checked, setChecked] = useState(defaultChecked);

    return (
        <div className="flex items-start gap-3">
            <input type="hidden" name={name} value={checked ? '1' : '0'} />
            <Checkbox
                id={name}
                checked={checked}
                onCheckedChange={(value) => setChecked(value === true)}
            />
            <div className="grid gap-1">
                <Label htmlFor={name}>{label}</Label>
                {hint && (
                    <p className="text-sm text-muted-foreground">{hint}</p>
                )}
            </div>
        </div>
    );
}

import { router } from '@inertiajs/react';
import { Field } from '@/components/form-field';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { Option } from '@/types';

/** Os preços são por delegação: escolhe a delegação da página (?branch=). */
export function BranchPicker({
    url,
    value,
    branches,
}: {
    url: string;
    value: string;
    branches: Option[];
}) {
    if (branches.length <= 1) {
        return null;
    }

    return (
        <Select
            value={value}
            onValueChange={(branch) =>
                router.get(url, { branch }, { preserveState: false })
            }
        >
            <SelectTrigger className="w-full sm:w-56" aria-label="Delegação">
                <SelectValue placeholder="Delegação" />
            </SelectTrigger>
            <SelectContent>
                {branches.map((b) => (
                    <SelectItem key={b.value} value={b.value}>
                        {b.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

export function TextField({
    label,
    name,
    error,
    defaultValue,
    type = 'text',
    required = false,
    optional = false,
    maxLength,
    mono = false,
    hint,
    inputMode,
    className,
    placeholder,
}: {
    label: string;
    name: string;
    error?: string;
    defaultValue?: string | number | null;
    type?: string;
    required?: boolean;
    optional?: boolean;
    maxLength?: number;
    mono?: boolean;
    hint?: string;
    inputMode?: 'decimal' | 'numeric' | 'text';
    className?: string;
    placeholder?: string;
}) {
    return (
        <Field
            label={label}
            name={name}
            error={error}
            optional={optional}
            hint={hint}
            className={className}
        >
            <Input
                id={name}
                name={name}
                type={type}
                required={required}
                maxLength={maxLength}
                inputMode={inputMode}
                placeholder={placeholder}
                defaultValue={defaultValue ?? ''}
                className={mono ? 'font-mono uppercase' : undefined}
            />
        </Field>
    );
}

export function SelectField({
    label,
    name,
    error,
    options,
    defaultValue,
    value,
    onValueChange,
    required = true,
    hint,
}: {
    label: string;
    name: string;
    error?: string;
    options: Option[];
    defaultValue?: string;
    value?: string;
    onValueChange?: (value: string) => void;
    required?: boolean;
    hint?: string;
}) {
    return (
        <Field label={label} name={name} error={error} hint={hint}>
            <Select
                name={name}
                defaultValue={defaultValue}
                value={value}
                onValueChange={onValueChange}
                required={required}
            >
                <SelectTrigger id={name} className="w-full">
                    <SelectValue placeholder="Seleccione" />
                </SelectTrigger>
                <SelectContent>
                    {options.map((o) => (
                        <SelectItem key={o.value} value={o.value}>
                            {o.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </Field>
    );
}

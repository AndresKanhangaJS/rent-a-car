import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { Option } from '@/types';

const ALL = '__all__';

/** Select de filtro com opção "Todos" (Radix não aceita valor vazio). */
export function FilterSelect({
    label,
    value,
    options,
    onChange,
    allLabel = 'Todos',
}: {
    label: string;
    value: string;
    options: Option[];
    onChange: (value: string) => void;
    allLabel?: string;
}) {
    return (
        <Select
            value={value === '' ? ALL : value}
            onValueChange={(v) => onChange(v === ALL ? '' : v)}
        >
            <SelectTrigger className="w-full md:w-44" aria-label={label}>
                <SelectValue placeholder={label} />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={ALL}>{allLabel}</SelectItem>
                {options.map((option) => (
                    <SelectItem key={option.value} value={option.value}>
                        {option.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

import { Plus, Trash2 } from 'lucide-react';
import { Field } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { moneyInput } from '@/lib/format';
import type { DamageOptions } from '@/pages/rentals/types';
import type { Option } from '@/types';

export const fuelLevels: Option[] = [
    { value: '0', label: 'Vazio' },
    { value: '1', label: '1/4' },
    { value: '2', label: '1/2' },
    { value: '3', label: '3/4' },
    { value: '4', label: 'Cheio' },
];

export function fuelLabel(level: number | null | undefined): string {
    return level === null || level === undefined
        ? '-'
        : (fuelLevels[level]?.label ?? '-');
}

export function SimpleSelect({
    id,
    label,
    value,
    options,
    onChange,
    error,
    placeholder,
    hint,
}: {
    id: string;
    label: string;
    value: string;
    options: Option[];
    onChange: (value: string) => void;
    error?: string;
    placeholder?: string;
    hint?: string;
}) {
    return (
        <Field label={label} name={id} error={error} hint={hint}>
            <Select value={value} onValueChange={onChange}>
                <SelectTrigger id={id} aria-invalid={!!error}>
                    <SelectValue placeholder={placeholder ?? 'Escolher'} />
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

export type DamageInput = {
    zone: string;
    type: string;
    severity: string;
    description: string;
};

export function DamagesEditor({
    damages,
    options,
    onChange,
    errors,
}: {
    damages: DamageInput[];
    options: DamageOptions;
    onChange: (damages: DamageInput[]) => void;
    errors: Record<string, string>;
}) {
    const set = (i: number, patch: Partial<DamageInput>) =>
        onChange(damages.map((d, j) => (j === i ? { ...d, ...patch } : d)));

    return (
        <div className="grid gap-3">
            {damages.length === 0 && (
                <p className="text-sm text-muted-foreground">
                    Sem danos registados.
                </p>
            )}
            {damages.map((d, i) => (
                <div
                    key={i}
                    className="grid gap-3 rounded-lg border p-3 sm:grid-cols-[1fr_1fr_1fr_auto]"
                >
                    <SimpleSelect
                        id={`damages.${i}.zone`}
                        label="Zona"
                        value={d.zone}
                        options={options.zones}
                        onChange={(zone) => set(i, { zone })}
                        error={errors[`damages.${i}.zone`]}
                    />
                    <SimpleSelect
                        id={`damages.${i}.type`}
                        label="Tipo"
                        value={d.type}
                        options={options.types}
                        onChange={(type) => set(i, { type })}
                        error={errors[`damages.${i}.type`]}
                    />
                    <SimpleSelect
                        id={`damages.${i}.severity`}
                        label="Gravidade"
                        value={d.severity}
                        options={options.severities}
                        onChange={(severity) => set(i, { severity })}
                        error={errors[`damages.${i}.severity`]}
                    />
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="self-end"
                        aria-label="Remover dano"
                        onClick={() =>
                            onChange(damages.filter((_, j) => j !== i))
                        }
                    >
                        <Trash2 />
                    </Button>
                    <Input
                        className="sm:col-span-4"
                        placeholder="Descrição (opcional)"
                        maxLength={500}
                        value={d.description}
                        onChange={(e) =>
                            set(i, { description: e.target.value })
                        }
                    />
                </div>
            ))}
            <Button
                type="button"
                variant="outline"
                className="justify-self-start"
                onClick={() =>
                    onChange([
                        ...damages,
                        {
                            zone: '',
                            type: '',
                            severity: 'minor',
                            description: '',
                        },
                    ])
                }
            >
                <Plus /> Adicionar dano
            </Button>
        </div>
    );
}

export type ChecklistInput = Record<
    string,
    { present: boolean; note: string; amount?: string }
>;

export function ChecklistEditor({
    items,
    value,
    onChange,
    withAmount = false,
    currency,
    decimals = 2,
}: {
    items: (Option & {
        out_present?: boolean | null;
        reference_amount?: number | null;
    })[];
    value: ChecklistInput;
    onChange: (value: ChecklistInput) => void;
    withAmount?: boolean;
    currency?: string;
    decimals?: number;
}) {
    if (items.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                A lista de verificação não tem itens activos.
            </p>
        );
    }

    return (
        <ul className="grid gap-2">
            {withAmount && (
                <li className="text-xs text-muted-foreground">
                    Item em falta: sem valor, cobra-se a referência. Um valor
                    acima da referência, ou num item sem referência, fica por
                    avaliar pelo gestor.
                </li>
            )}
            {items.map((item) => {
                const mark = value[item.value] ?? { present: true, note: '' };
                const set = (patch: Partial<typeof mark>) =>
                    onChange({ ...value, [item.value]: { ...mark, ...patch } });

                return (
                    <li
                        key={item.value}
                        className="grid items-center gap-2 sm:grid-cols-[1fr_auto]"
                    >
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={mark.present}
                                onCheckedChange={(c) =>
                                    set({ present: c === true })
                                }
                            />
                            {item.label}
                            {item.out_present === false && (
                                <span className="text-xs text-muted-foreground">
                                    (já faltava na entrega)
                                </span>
                            )}
                        </label>
                        {!mark.present && withAmount && (
                            <Input
                                inputMode="decimal"
                                className="w-full sm:w-40"
                                aria-label={`Valor a cobrar por ${item.label}`}
                                placeholder={
                                    item.reference_amount != null
                                        ? `Referência ${moneyInput(item.reference_amount, decimals)}`
                                        : `Valor (${currency ?? ''})`
                                }
                                value={mark.amount ?? ''}
                                onChange={(e) =>
                                    set({ amount: e.target.value })
                                }
                            />
                        )}
                    </li>
                );
            })}
        </ul>
    );
}

/** Lista inicial: todos os itens presentes. */
export function initialChecklist(items: Option[]): ChecklistInput {
    return Object.fromEntries(
        items.map((i) => [i.value, { present: true, note: '' }]),
    );
}

export function payloadChecklist(
    value: ChecklistInput,
    withAmount: boolean,
): Record<string, { present: boolean; note: string; amount?: string }> {
    return Object.fromEntries(
        Object.entries(value).map(([id, m]) => [
            id,
            withAmount && !m.present
                ? { present: m.present, note: m.note, amount: m.amount ?? '' }
                : { present: m.present, note: m.note },
        ]),
    );
}

import { router, usePage } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { update } from '@/routes/active-branch';

const ALL = '__all__';

/**
 * Delegação activa (RF-08): filtro por defeito da operação. Só aparece com mais de uma opção.
 * Papéis globais podem escolher "Todas as delegações".
 */
export function BranchSwitcher() {
    const { auth } = usePage().props;
    const isGlobal = auth.role?.global ?? false;
    const options = auth.branches;

    if (options.length + (isGlobal ? 1 : 0) <= 1) {
        return auth.activeBranch ? (
            <span className="hidden items-center gap-2 text-sm text-muted-foreground sm:flex">
                <Building2 className="size-4" aria-hidden />
                {auth.activeBranch.name}
            </span>
        ) : null;
    }

    const change = (value: string) => {
        router.put(
            update().url,
            { branch_id: value === ALL ? null : Number(value) },
            { preserveScroll: true },
        );
    };

    return (
        <Select
            value={auth.activeBranch ? String(auth.activeBranch.id) : ALL}
            onValueChange={change}
        >
            <SelectTrigger
                size="sm"
                className="w-44 sm:w-56"
                aria-label="Delegação activa"
            >
                <Building2 className="size-4" aria-hidden />
                <SelectValue />
            </SelectTrigger>
            <SelectContent align="end">
                {isGlobal && (
                    <SelectItem value={ALL}>Todas as delegações</SelectItem>
                )}
                {options.map((branch) => (
                    <SelectItem key={branch.id} value={String(branch.id)}>
                        {branch.name}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

import { Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Field } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import customersRoutes from '@/routes/customers';

export type CustomerHit = {
    id: number;
    name: string;
    document: string | null;
    phone: string;
    status_label: string;
};

/** Pesquisa de clientes da delegação (reservas e contratos). */
export function CustomerSearch({
    branchId,
    selected,
    error,
    onSelect,
}: {
    branchId: string;
    selected: { name: string } | null;
    error?: string;
    onSelect: (id: number | null, hit?: CustomerHit) => void;
}) {
    const [term, setTerm] = useState('');
    const [hits, setHits] = useState<CustomerHit[]>([]);
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        if (term.trim().length < 2) {
            setHits([]);

            return;
        }

        const t = setTimeout(async () => {
            setLoading(true);

            try {
                const url = `${customersRoutes.lookup().url}?${new URLSearchParams({ q: term, branch: branchId })}`;
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                });
                const json = await response.json();
                setHits((json.data ?? []) as CustomerHit[]);
            } finally {
                setLoading(false);
            }
        }, 300);

        return () => clearTimeout(t);
    }, [term, branchId]);

    if (selected) {
        return (
            <div className="flex items-center justify-between gap-3 rounded-lg border p-3">
                <span className="font-medium">{selected.name}</span>
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => onSelect(null)}
                >
                    Trocar
                </Button>
            </div>
        );
    }

    return (
        <Field
            label="Pesquisar cliente"
            name="customer_search"
            error={error}
            hint="Nome, documento, NIF ou telefone (clientes desta delegação)."
        >
            <div className="relative">
                <Search className="absolute top-2.5 left-3 size-4 text-muted-foreground" />
                <Input
                    id="customer_search"
                    className="pl-9"
                    value={term}
                    onChange={(e) => setTerm(e.target.value)}
                />
                {loading && <Spinner className="absolute top-2.5 right-3" />}
            </div>
            {hits.length > 0 && (
                <ul className="divide-y rounded-lg border">
                    {hits.map((h) => (
                        <li key={h.id}>
                            <button
                                type="button"
                                className="flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-muted"
                                onClick={() => {
                                    onSelect(h.id, h);
                                    setTerm('');
                                    setHits([]);
                                }}
                            >
                                <span>
                                    <span className="font-medium">
                                        {h.name}
                                    </span>
                                    <span className="ml-2 font-mono text-xs text-muted-foreground">
                                        {h.document ?? h.phone}
                                    </span>
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {h.status_label}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </Field>
    );
}

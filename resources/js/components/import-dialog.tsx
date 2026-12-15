import { Form } from '@inertiajs/react';
import { Download, Upload } from 'lucide-react';
import { useState } from 'react';
import { Field } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import imports from '@/routes/imports';

/**
 * Importação de ficheiro (ADR 009): modelo .xlsx para download + carregamento.
 * A validação completa acontece no servidor; nada é gravado se houver erros.
 */
export function ImportDialog({
    type,
    label,
    triggerLabel = 'Importar',
}: {
    type: string;
    label: string;
    triggerLabel?: string;
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">
                    <Upload /> {triggerLabel}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Importar {label.toLowerCase()}</DialogTitle>
                    <DialogDescription>
                        Descarregue o modelo, preencha uma linha por registo e
                        carregue o ficheiro (.xlsx ou .csv, até 5 MB e 5.000
                        linhas). Se alguma linha tiver erros, nada é importado e
                        recebe o relatório com a linha e o erro.
                    </DialogDescription>
                </DialogHeader>

                <Button variant="secondary" asChild className="w-fit">
                    <a href={imports.template(type).url}>
                        <Download /> Descarregar modelo
                    </a>
                </Button>

                <Form
                    {...imports.store.form()}
                    transform={(data) => ({ ...data, type })}
                    className="grid gap-4"
                    onSuccess={() => setOpen(false)}
                >
                    {({ processing, errors }) => (
                        <>
                            <Field
                                label="Ficheiro"
                                name="file"
                                error={errors.file ?? errors.type}
                            >
                                <Input
                                    id="file"
                                    name="file"
                                    type="file"
                                    required
                                    accept=".xlsx,.csv"
                                />
                            </Field>
                            <DialogFooter>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Carregar e validar
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

import { Form, Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { store } from '@/routes/mfa-enrolment';

type Props = {
    email: string;
    status?: string;
};

export default function MfaEnrolment({ email, status }: Props) {
    return (
        <>
            <Head title="Configurar autenticação em dois passos" />

            <div className="space-y-4 text-center text-sm text-muted-foreground">
                <p>
                    Enviámos um link para <strong>{email}</strong>. Abra-o neste
                    browser para configurar a autenticação em dois passos. O
                    link é válido durante 30 minutos.
                </p>

                {status && (
                    <p className="font-medium text-success" role="status">
                        {status}
                    </p>
                )}
            </div>

            <Form {...store.form()} className="mt-6 space-y-6 text-center">
                {({ processing }) => (
                    <>
                        <Button disabled={processing} variant="secondary">
                            {processing && <Spinner />}
                            Reenviar link
                        </Button>

                        <TextLink
                            href={logout()}
                            className="mx-auto block text-sm"
                        >
                            Terminar sessão
                        </TextLink>
                    </>
                )}
            </Form>
        </>
    );
}

MfaEnrolment.layout = {
    title: 'Autenticação em dois passos',
    description:
        'O seu perfil exige um segundo factor. Por segurança, confirme o acesso ao seu email antes de o configurar.',
};

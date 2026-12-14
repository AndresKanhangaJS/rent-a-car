import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import Heading from '@/components/heading';
import { edit as editAppearance } from '@/routes/appearance';

export default function Appearance() {
    return (
        <>
            <Head title="Definições de aparência" />

            <h1 className="sr-only">Definições de aparência</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Definições de aparência"
                    description="Actualize as definições de aparência da sua conta"
                />
                <AppearanceTabs />
            </div>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: 'Definições de aparência',
            href: editAppearance(),
        },
    ],
};

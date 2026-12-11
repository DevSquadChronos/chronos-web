import { Head, useForm } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import { useState } from 'react';
import { Trans, useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/join';

type JoinableOrganization = {
    id: number;
    name: string;
    slug: string;
};

type Props = {
    readonly organizations: JoinableOrganization[];
    readonly emailDomain: string;
};

export default function Join({ organizations, emailDomain }: Props) {
    const { t } = useTranslation();
    const [selectedId, setSelectedId] = useState<number | null>(
        organizations.length === 1 ? organizations[0].id : null,
    );

    const form = useForm({ organization_id: 0 });

    function join() {
        if (selectedId === null) {
            return;
        }

        form.transform(() => ({ organization_id: selectedId }));
        form.post(store.url());
    }

    return (
        <>
            <Head title={t('Join an organization')} />

            <div className="flex flex-col gap-6">
                <div className="grid gap-2">
                    {organizations.map((organization) => (
                        <button
                            key={organization.id}
                            type="button"
                            aria-pressed={selectedId === organization.id}
                            onClick={() => setSelectedId(organization.id)}
                            className={`flex items-center gap-3 rounded-lg border p-4 text-left transition-colors ${
                                selectedId === organization.id
                                    ? 'border-ring bg-muted'
                                    : 'border-border hover:bg-muted'
                            }`}
                        >
                            <Building2 className="size-5 shrink-0 text-muted-foreground" />
                            <span className="font-medium">
                                {organization.name}
                            </span>
                        </button>
                    ))}
                </div>

                <Button
                    type="button"
                    size="lg"
                    display="block"
                    disabled={selectedId === null || form.processing}
                    onClick={join}
                >
                    {form.processing && <Spinner />}
                    {t('Join organization')}
                </Button>

                <p className="text-center text-sm text-muted-foreground">
                    <Trans
                        i18nKey="You are seeing these because they allow anyone with an <b>@{{emailDomain}}</b> address to join."
                        values={{ emailDomain }}
                        components={{
                            b: <span className="font-medium" />,
                        }}
                    />
                </p>
            </div>
        </>
    );
}

Join.layout = {
    titleKey: 'Join an organization',
    descriptionKey:
        'These organizations recognize your email domain. Choose the one you came for.',
};

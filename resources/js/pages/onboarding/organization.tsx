import { Form, Head, setLayoutProps, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { store } from '@/routes/onboarding/organization';

export default function OnboardingOrganization() {
    const { can } = usePage().props;
    const { t } = useTranslation();

    if (!can.createOrganization) {
        return <OrganizationCreationUnavailable />;
    }

    return (
        <>
            <Head title={t('Name your organization')} />

            <Form
                {...store.form()}
                disableWhileProcessing
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="name">
                                {t('Organization name')}
                            </Label>
                            <Input
                                id="name"
                                type="text"
                                required
                                minLength={2}
                                maxLength={60}
                                autoFocus
                                name="name"
                                placeholder={t('Acme Inc')}
                            />
                            <InputError message={errors.name} />
                        </div>

                        <Button type="submit" size="lg" display="block">
                            {processing && <Spinner />}
                            {t('Continue')}
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

function OrganizationCreationUnavailable() {
    const { t } = useTranslation();

    setLayoutProps<{ titleKey: string; descriptionKey: string }>({
        titleKey: 'Organization creation unavailable',
        descriptionKey: 'You are not part of an organization yet.',
    });

    return (
        <>
            <Head title={t('Organization creation unavailable')} />

            <div className="flex flex-col gap-5">
                <p className="text-sm text-body">
                    {t(
                        'Creating organizations is currently unavailable. Ask your organization admin for an invite.',
                    )}
                </p>

                <TextLink href={logout()} className="text-center text-sm">
                    {t('Log out')}
                </TextLink>
            </div>
        </>
    );
}

OnboardingOrganization.layout = {
    titleKey: 'Name your organization',
    descriptionKey:
        'Give your organization a name before you get started. You can change it later.',
};

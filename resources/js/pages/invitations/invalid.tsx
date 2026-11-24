import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import TextLink from '@/components/text-link';
import { login } from '@/routes';

export default function InvitationInvalid() {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('invitations.invalid.headTitle')} />

            <div className="flex min-h-svh flex-col items-center justify-center gap-4 p-6 text-center">
                <h1 className="text-xl font-semibold">
                    {t('invitations.invalid.title')}
                </h1>
                <p className="max-w-md text-muted-foreground">
                    {t('invitations.invalid.description')}
                </p>
                <TextLink href={login()}>
                    {t('invitations.invalid.goToLogin')}
                </TextLink>
            </div>
        </>
    );
}

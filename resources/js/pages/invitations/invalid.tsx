import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import TextLink from '@/components/text-link';
import { login } from '@/routes';

export default function InvitationInvalid() {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('Invitation no longer valid')} />

            <div className="flex min-h-svh flex-col items-center justify-center gap-4 p-6 text-center">
                <h1 className="text-xl font-semibold">
                    {t('This invitation link is no longer valid')}
                </h1>
                <p className="max-w-md text-muted-foreground">
                    {t(
                        'It may have expired or already been used. Ask whoever invited you to send a new invitation.',
                    )}
                </p>
                <TextLink href={login()}>{t('Go to login')}</TextLink>
            </div>
        </>
    );
}

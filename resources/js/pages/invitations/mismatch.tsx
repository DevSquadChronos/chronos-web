import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';

type Props = {
    readonly email: string;
};

export default function InvitationMismatch({ email }: Props) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('invitations.mismatch.headTitle')} />

            <div className="flex min-h-svh flex-col items-center justify-center gap-4 p-6 text-center">
                <h1 className="text-xl font-semibold">
                    {t('invitations.mismatch.title')}
                </h1>
                <p className="max-w-md text-muted-foreground">
                    {t('invitations.mismatch.description', { email })}
                </p>
            </div>
        </>
    );
}

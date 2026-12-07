import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';

type Props = {
    readonly email: string;
};

export default function InvitationMismatch({ email }: Props) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('Invitation is for a different account')} />

            <div className="flex min-h-svh flex-col items-center justify-center gap-4 p-6 text-center">
                <h1 className="text-xl font-semibold">
                    {t('This invitation is for a different email address')}
                </h1>
                <p className="max-w-md text-muted-foreground">
                    {t(
                        "You're currently logged in, but this invitation was sent to {{email}}. Log out and open the invitation link again to accept it with that account.",
                        { email },
                    )}
                </p>
            </div>
        </>
    );
}

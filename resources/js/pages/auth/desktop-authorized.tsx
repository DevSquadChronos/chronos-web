import { Head } from '@inertiajs/react';
import { useEffect } from 'react';
import { Trans, useTranslation } from 'react-i18next';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { home, logout } from '@/routes';

const ERROR_MESSAGE_KEYS: Record<string, string> = {
    invalid_request:
        'This sign-in link is missing something or is no longer valid. Start the sign-in again from the Chronos desktop app.',
    impersonating:
        'Desktop sign-in is unavailable while you are impersonating another member. Stop impersonating first, then sign in to the desktop app as yourself.',
};

const FALLBACK_ERROR_MESSAGE_KEY =
    'We could not complete this desktop sign-in. Start it again from the Chronos desktop app.';

type DesktopAuthorizedProps = {
    readonly email: string | null;
    readonly callbackUrl: string | null;
    readonly error: string | null;
};

export default function DesktopAuthorized({
    email,
    callbackUrl,
    error,
}: DesktopAuthorizedProps) {
    const { t } = useTranslation();
    const handedOff = error === null && callbackUrl !== null;

    useEffect(() => {
        if (!handedOff) {
            return;
        }

        globalThis.location.href = callbackUrl;
    }, [handedOff, callbackUrl]);

    if (!handedOff) {
        return (
            <>
                <Head title={t('Desktop sign-in')} />

                <div className="flex flex-col gap-5">
                    <p className="text-sm text-body">
                        {t(
                            (error !== null && ERROR_MESSAGE_KEYS[error]) ||
                                FALLBACK_ERROR_MESSAGE_KEY,
                        )}
                    </p>

                    <TextLink href={home()} className="text-center text-sm">
                        {t('Back to Chronos')}
                    </TextLink>
                </div>
            </>
        );
    }

    return (
        <>
            <Head title={t('Desktop sign-in')} />

            <div className="flex flex-col gap-5">
                <p className="text-sm text-body">
                    <Trans
                        i18nKey="You're signed in as <b>{{email}}</b>. Taking you back to the Chronos app now."
                        values={{ email: email ?? '' }}
                        components={{
                            b: <span className="font-medium text-foreground" />,
                        }}
                    />
                </p>

                <Button asChild size="lg" display="block">
                    <a href={callbackUrl}>{t('Open Chronos app')}</a>
                </Button>

                <TextLink href={logout()} className="text-center text-sm">
                    {t('Not you? Sign out')}
                </TextLink>
            </div>
        </>
    );
}

DesktopAuthorized.layout = {
    titleKey: 'Desktop sign-in',
    descriptionKey: 'Finish connecting the Chronos desktop app.',
};

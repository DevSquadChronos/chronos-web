import { Head } from '@inertiajs/react';
import { useEffect } from 'react';
import { Trans, useTranslation } from 'react-i18next';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { home, logout } from '@/routes';

const ERROR_MESSAGE_KEYS: Record<string, string> = {
    invalid_request: 'auth.desktop.error.invalidRequest',
    impersonating: 'auth.desktop.error.impersonating',
};

const FALLBACK_ERROR_MESSAGE_KEY = 'auth.desktop.error.fallback';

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
                <Head title={t('auth.desktop.headTitle')} />

                <div className="flex flex-col gap-5">
                    <p className="text-sm text-body">
                        {t(
                            (error !== null && ERROR_MESSAGE_KEYS[error]) ||
                                FALLBACK_ERROR_MESSAGE_KEY,
                        )}
                    </p>

                    <TextLink href={home()} className="text-center text-sm">
                        {t('auth.desktop.backToChronos')}
                    </TextLink>
                </div>
            </>
        );
    }

    return (
        <>
            <Head title={t('auth.desktop.headTitle')} />

            <div className="flex flex-col gap-5">
                <p className="text-sm text-body">
                    <Trans
                        i18nKey="auth.desktop.signedInAs"
                        values={{ email: email ?? '' }}
                        components={{
                            b: <span className="font-medium text-foreground" />,
                        }}
                    />
                </p>

                <Button asChild size="lg" display="block">
                    <a href={callbackUrl}>{t('auth.desktop.openApp')}</a>
                </Button>

                <TextLink href={logout()} className="text-center text-sm">
                    {t('auth.desktop.notYou')}
                </TextLink>
            </div>
        </>
    );
}

DesktopAuthorized.layout = {
    titleKey: 'auth.desktop.title',
    descriptionKey: 'auth.desktop.description',
};

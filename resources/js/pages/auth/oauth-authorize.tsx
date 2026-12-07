import { Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Trans, useTranslation } from 'react-i18next';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { home, logout } from '@/routes';
import { approve, deny } from '@/routes/passport/authorizations';

const ERROR_MESSAGE_KEYS: Record<string, string> = {
    impersonating:
        'You cannot connect an AI assistant while you are impersonating another member. Stop impersonating first, then connect it as yourself.',
    expired:
        'This connection request expired or was already used. Start again from the assistant.',
    consent_required:
        'This assistant tried to connect without asking you. Start again from the assistant and approve the connection.',
    unknown_client:
        'Chronos no longer recognizes this assistant. Remove Chronos from the assistant, add it again, and connect.',
};

const FALLBACK_ERROR_MESSAGE_KEY =
    'We could not connect this AI assistant. Start again from the assistant.';

type Choice = 'approve' | 'deny';

type OAuthAuthorizeProps = {
    readonly clientName: string | null;
    readonly returnTo: string | null;
    readonly email: string | null;
    readonly authToken: string | null;
    readonly csrfToken: string | null;
    readonly error: string | null;
};

export default function OAuthAuthorize({
    clientName,
    returnTo,
    email,
    authToken,
    csrfToken,
    error,
}: OAuthAuthorizeProps) {
    const { t } = useTranslation();
    const [choice, setChoice] = useState<Choice | null>(null);

    useEffect(() => {
        const reset = (event: PageTransitionEvent) =>
            event.persisted && setChoice(null);

        window.addEventListener('pageshow', reset);

        return () => window.removeEventListener('pageshow', reset);
    }, []);

    if (error !== null || authToken === null || csrfToken === null) {
        return (
            <>
                <Head title={t('Connect an AI assistant')} />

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
            <Head title={t('Connect an AI assistant')} />

            <div className="flex flex-col gap-5">
                <div className="flex flex-col gap-3 text-sm text-body">
                    <p className="break-words">
                        <Trans
                            i18nKey="<b>{{name}}</b> wants to use Chronos for you, signed in as <b>{{email}}</b>."
                            values={{
                                name: clientName ?? t('An AI assistant'),
                                email: email ?? '',
                            }}
                            components={{
                                b: (
                                    <span className="font-medium text-foreground" />
                                ),
                            }}
                        />
                    </p>
                    <ul className="list-disc space-y-1 pl-5 text-muted-foreground">
                        <li>
                            {t('It can read the time you can see in Chronos.')}
                        </li>
                        <li>
                            {t(
                                "It can start and pause your timer in the desktop app and edit your own time entries, with a reason. It cannot change anyone else's time.",
                            )}
                        </li>
                        <li>
                            {t(
                                'It works in one organization only: the one in the server address you added. There it sees the same people, projects and hours you see.',
                            )}
                        </li>
                        <li>
                            {t(
                                'You can disconnect it at any time in Settings → Integrations.',
                            )}
                        </li>
                    </ul>
                    {returnTo !== null && (
                        <p className="break-words text-muted-foreground">
                            <Trans
                                i18nKey="After you choose, you'll go back to <b>{{returnTo}}</b>."
                                values={{ returnTo }}
                                components={{
                                    b: (
                                        <span className="font-medium text-foreground" />
                                    ),
                                }}
                            />
                        </p>
                    )}
                </div>

                <div className="flex flex-col gap-2">
                    <form
                        {...approve.form()}
                        className="flex flex-col"
                        onSubmit={() => setChoice('approve')}
                    >
                        <input type="hidden" name="_token" value={csrfToken} />
                        <input
                            type="hidden"
                            name="auth_token"
                            value={authToken}
                        />
                        <Button
                            type="submit"
                            size="lg"
                            display="block"
                            disabled={choice !== null}
                        >
                            {choice === 'approve' && <Spinner />}
                            {t('Connect')}
                        </Button>
                    </form>

                    <form
                        {...deny.form()}
                        className="flex flex-col"
                        onSubmit={() => setChoice('deny')}
                    >
                        <input type="hidden" name="_token" value={csrfToken} />
                        <input
                            type="hidden"
                            name="auth_token"
                            value={authToken}
                        />
                        <Button
                            type="submit"
                            size="lg"
                            display="block"
                            variant="outline-neutral"
                            disabled={choice !== null}
                        >
                            {choice === 'deny' && <Spinner />}
                            {t('Cancel')}
                        </Button>
                    </form>
                </div>

                <TextLink href={logout()} className="text-center text-sm">
                    {t('Not you? Sign out')}
                </TextLink>
            </div>
        </>
    );
}

OAuthAuthorize.layout = {
    titleKey: 'Connect an AI assistant',
    descriptionKey: 'Let an AI assistant read and track your Chronos time.',
};

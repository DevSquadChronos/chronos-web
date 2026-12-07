import { Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { home, logout } from '@/routes';
import { approve, deny } from '@/routes/passport/authorizations';

const ERROR_MESSAGES: Record<string, string> = {
    impersonating:
        'You cannot connect an AI assistant while you are impersonating another member. Stop impersonating first, then connect it as yourself.',
    expired:
        'This connection request expired or was already used. Start again from the assistant.',
    consent_required:
        'This assistant tried to connect without asking you. Start again from the assistant and approve the connection.',
    unknown_client:
        'Chronos no longer recognizes this assistant. Remove Chronos from the assistant, add it again, and connect.',
};

const FALLBACK_ERROR_MESSAGE =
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
                <Head title="Connect an AI assistant" />

                <div className="flex flex-col gap-5">
                    <p className="text-sm text-body">
                        {(error !== null && ERROR_MESSAGES[error]) ||
                            FALLBACK_ERROR_MESSAGE}
                    </p>

                    <TextLink href={home()} className="text-center text-sm">
                        Back to Chronos
                    </TextLink>
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Connect an AI assistant" />

            <div className="flex flex-col gap-5">
                <div className="flex flex-col gap-3 text-sm text-body">
                    <p className="break-words">
                        <span className="font-medium text-foreground">
                            {clientName ?? 'An AI assistant'}
                        </span>{' '}
                        wants to use Chronos for you, signed in as{' '}
                        <span className="font-medium text-foreground">
                            {email}
                        </span>
                        .
                    </p>
                    <ul className="list-disc space-y-1 pl-5 text-muted-foreground">
                        <li>It can read the time you can see in Chronos.</li>
                        <li>
                            It can start and pause your timer in the desktop app
                            and edit your own time entries, with a reason. It
                            cannot change anyone else&apos;s time.
                        </li>
                        <li>
                            It works in one organization only: the one in the
                            server address you added. There it sees the same
                            people, projects and hours you see.
                        </li>
                        <li>
                            You can disconnect it at any time in Settings →
                            Integrations.
                        </li>
                    </ul>
                    {returnTo !== null && (
                        <p className="break-words text-muted-foreground">
                            After you choose, you&apos;ll go back to{' '}
                            <span className="font-medium text-foreground">
                                {returnTo}
                            </span>
                            .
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
                            Connect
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
                            Cancel
                        </Button>
                    </form>
                </div>

                <TextLink href={logout()} className="text-center text-sm">
                    Not you? Sign out
                </TextLink>
            </div>
        </>
    );
}

OAuthAuthorize.layout = {
    title: 'Connect an AI assistant',
    description: 'Let an AI assistant read and track your Chronos time.',
};

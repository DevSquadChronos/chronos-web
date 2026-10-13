import { Head } from '@inertiajs/react';
import { useEffect } from 'react';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { home, logout } from '@/routes';

const ERROR_MESSAGES: Record<string, string> = {
    invalid_request:
        'This sign-in link is missing something or is no longer valid. Start the sign-in again from the Chronos desktop app.',
    impersonating:
        'Desktop sign-in is unavailable while you are impersonating another member. Stop impersonating first, then sign in to the desktop app as yourself.',
};

const FALLBACK_ERROR_MESSAGE =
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
                <Head title="Desktop sign-in" />

                <div className="flex flex-col gap-5">
                    <p className="text-sm text-muted-foreground">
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
            <Head title="Desktop sign-in" />

            <div className="flex flex-col gap-5">
                <p className="text-sm text-muted-foreground">
                    You&apos;re signed in as{' '}
                    <span className="font-medium text-foreground">{email}</span>
                    . Taking you back to the Chronos app now.
                </p>

                <Button asChild size="lg" display="block">
                    <a href={callbackUrl}>Open Chronos app</a>
                </Button>

                <TextLink href={logout()} className="text-center text-sm">
                    Not you? Sign out
                </TextLink>
            </div>
        </>
    );
}

DesktopAuthorized.layout = {
    title: 'Desktop sign-in',
    description: 'Finish connecting the Chronos desktop app.',
};

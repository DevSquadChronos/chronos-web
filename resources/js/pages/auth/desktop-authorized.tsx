import { Head } from '@inertiajs/react';
import { useEffect } from 'react';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { logout } from '@/routes';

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
    useEffect(() => {
        if (error !== null || callbackUrl === null) {
            return;
        }

        globalThis.location.href = callbackUrl;
    }, [callbackUrl, error]);

    if (error !== null) {
        return (
            <>
                <Head title="Desktop sign-in" />

                <p className="text-sm text-muted-foreground">
                    We couldn&apos;t complete the desktop sign-in. Start it
                    again from the Chronos app.
                </p>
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
                    <a href={callbackUrl ?? undefined}>Open Chronos app</a>
                </Button>

                <TextLink href={logout()} className="text-center text-sm">
                    Not you? Sign out
                </TextLink>
            </div>
        </>
    );
}

DesktopAuthorized.layout = {
    title: 'Return to Chronos',
    description:
        'Your browser is handing this sign-in back to the Chronos desktop app.',
};

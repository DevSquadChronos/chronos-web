import { Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { login } from '@/routes';

export default function InvitationInvalid() {
    return (
        <>
            <Head title="Invitation no longer valid" />

            <div className="flex min-h-svh flex-col items-center justify-center gap-4 p-6 text-center">
                <h1 className="text-xl font-semibold">
                    This invitation link is no longer valid
                </h1>
                <p className="max-w-md text-muted-foreground">
                    It may have expired or already been used. Ask whoever
                    invited you to send a new invitation.
                </p>
                <TextLink href={login()}>Go to login</TextLink>
            </div>
        </>
    );
}

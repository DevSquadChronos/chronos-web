import { Head } from '@inertiajs/react';

type Props = {
    readonly email: string;
};

export default function InvitationMismatch({ email }: Props) {
    return (
        <>
            <Head title="Invitation is for a different account" />

            <div className="flex min-h-svh flex-col items-center justify-center gap-4 p-6 text-center">
                <h1 className="text-xl font-semibold">
                    This invitation is for a different email address
                </h1>
                <p className="max-w-md text-muted-foreground">
                    You're currently logged in, but this invitation was sent to{' '}
                    {email}. Log out and open the invitation link again to
                    accept it with that account.
                </p>
            </div>
        </>
    );
}

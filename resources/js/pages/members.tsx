import { Head } from '@inertiajs/react';

type Member = {
    id: number;
    name: string;
    email: string;
    role: string;
};

type PendingInvitation = {
    id: number;
    email: string;
    role: string;
    invitedBy: string;
    createdAt: string;
};

type Role = {
    value: string;
    label: string;
};

type Permission = {
    key: string;
    label: string;
    description: string;
};

type Props = {
    readonly members: Member[];
    readonly pendingInvitations: PendingInvitation[];
    readonly roles: Role[];
    readonly permissions: Permission[];
};

export default function Members({ members, pendingInvitations }: Props) {
    return (
        <>
            <Head title="Members" />

            <div>
                <h1 className="text-2xl font-bold">Members</h1>
                <p className="mt-2 text-muted-foreground">
                    {members.length} member(s), {pendingInvitations.length}{' '}
                    pending invitation(s)
                </p>
            </div>
        </>
    );
}

import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import CancelInvitationDialog from '@/components/cancel-invitation-dialog';
import Heading from '@/components/heading';
import InviteMemberDialog from '@/components/invite-member-dialog';
import RolePermissionsDialog from '@/components/role-permissions-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { destroy } from '@/routes/invitations';
import { show } from '@/routes/members';
import type { Organization } from '@/types';

type Member = {
    id: number;
    name: string;
    email: string;
    role: string;
    permissions: string[];
    canManage: boolean;
};

type PendingInvitation = {
    id: number;
    email: string;
    role: string;
    permissions: string[];
    invitedBy: string;
    createdAt: string;
};

type RoleOption = {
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
    readonly roles: RoleOption[];
    readonly permissions: Permission[];
    readonly canCreateRole: boolean;
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function Members({
    members,
    pendingInvitations,
    roles,
    permissions,
    canCreateRole,
}: Props) {
    const [inviteOpen, setInviteOpen] = useState(false);
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );
    const { submit: submitCancel } = useForm();

    function cancelInvitation(invitationId: number) {
        if (!currentOrganization) {
            return;
        }

        submitCancel(
            'delete',
            destroy.url({
                organization: currentOrganization.slug,
                invitation: invitationId,
            }),
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title="Members" />

            <div className="flex items-center justify-between">
                <div>
                    <h1 className="text-2xl font-bold">Members</h1>
                    <p className="mt-2 text-muted-foreground">
                        People in your organization, and invitations waiting to
                        be accepted.
                    </p>
                </div>

                <Button onClick={() => setInviteOpen(true)}>
                    Invite member
                </Button>
            </div>

            <Card>
                <CardContent>
                    <Heading variant="small" title="Active members" />

                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Name</TableHead>
                                <TableHead>Email</TableHead>
                                <TableHead>Role</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {members.map((member) => (
                                <TableRow key={member.id}>
                                    <TableCell>
                                        {currentOrganization &&
                                        member.canManage ? (
                                            <Link
                                                href={show.url({
                                                    organization:
                                                        currentOrganization.slug,
                                                    user: member.id,
                                                })}
                                                className="font-medium underline-offset-4 hover:underline"
                                            >
                                                {member.name}
                                            </Link>
                                        ) : (
                                            member.name
                                        )}
                                    </TableCell>
                                    <TableCell>{member.email}</TableCell>
                                    <TableCell>
                                        <RolePermissionsDialog
                                            role={member.role}
                                            permissionKeys={member.permissions}
                                            permissions={permissions}
                                        />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>

            <Card>
                <CardContent>
                    <Heading variant="small" title="Pending invitations" />

                    {pendingInvitations.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No pending invitations.
                        </p>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Email</TableHead>
                                    <TableHead>Role</TableHead>
                                    <TableHead>Invited by</TableHead>
                                    <TableHead>Date</TableHead>
                                    <TableHead />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {pendingInvitations.map((invitation) => (
                                    <TableRow key={invitation.id}>
                                        <TableCell>
                                            {invitation.email}
                                        </TableCell>
                                        <TableCell>
                                            <RolePermissionsDialog
                                                role={invitation.role}
                                                permissionKeys={
                                                    invitation.permissions
                                                }
                                                permissions={permissions}
                                            />
                                        </TableCell>
                                        <TableCell>
                                            {invitation.invitedBy}
                                        </TableCell>
                                        <TableCell>
                                            {invitation.createdAt}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <CancelInvitationDialog
                                                email={invitation.email}
                                                onConfirm={() =>
                                                    cancelInvitation(
                                                        invitation.id,
                                                    )
                                                }
                                            />
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </CardContent>
            </Card>

            {currentOrganization && (
                <InviteMemberDialog
                    open={inviteOpen}
                    onOpenChange={setInviteOpen}
                    organization={{ slug: currentOrganization.slug }}
                    roles={roles}
                    permissions={permissions}
                    canCreateRole={canCreateRole}
                />
            )}
        </>
    );
}

import { Head, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InviteMemberDialog from '@/components/invite-member-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { destroy } from '@/routes/invitations';
import type { Organization } from '@/types';

type Member = {
    id: number;
    name: string;
    email: string;
    role: string;
    permissions: string[];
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

function RolePermissionsCell({
    role,
    permissionKeys,
    permissions,
}: {
    role: string;
    permissionKeys: string[];
    permissions: Permission[];
}) {
    const grantedPermissions = permissions.filter((permission) =>
        permissionKeys.includes(permission.key),
    );

    return (
        <Dialog>
            <DialogTrigger className="cursor-pointer bg-transparent p-0 text-left font-normal underline-offset-4 hover:underline">
                {role}
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{role}</DialogTitle>
                    <DialogDescription>
                        Permissions granted by this role.
                    </DialogDescription>
                </DialogHeader>
                <ul className="grid gap-3">
                    {grantedPermissions.length === 0 ? (
                        <li className="text-sm text-muted-foreground">
                            No permissions.
                        </li>
                    ) : (
                        grantedPermissions.map((permission) => (
                            <li key={permission.key} className="text-sm">
                                <span className="font-medium">
                                    {permission.label}
                                </span>
                                <span className="block text-muted-foreground">
                                    {permission.description}
                                </span>
                            </li>
                        ))
                    )}
                </ul>
            </DialogContent>
        </Dialog>
    );
}

type Props = {
    readonly members: Member[];
    readonly pendingInvitations: PendingInvitation[];
    readonly roles: RoleOption[];
    readonly permissions: Permission[];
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
                                    <TableCell>{member.name}</TableCell>
                                    <TableCell>{member.email}</TableCell>
                                    <TableCell>
                                        <RolePermissionsCell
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
                                            <RolePermissionsCell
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
                                            <Button
                                                type="button"
                                                variant="destructive-soft"
                                                size="sm"
                                                onClick={() =>
                                                    cancelInvitation(
                                                        invitation.id,
                                                    )
                                                }
                                            >
                                                Cancel
                                            </Button>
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
                />
            )}
        </>
    );
}

import { useForm } from '@inertiajs/react';
import { MoreHorizontal, Send, Trash2 } from 'lucide-react';
import { useState } from 'react';
import CancelInvitationDialog from '@/components/cancel-invitation-dialog';
import MembersFilterBar from '@/components/members/members-filter-bar';
import PaginationFooter from '@/components/pagination-footer';
import ResendInvitationDialog from '@/components/resend-invitation-dialog';
import RolePermissionsDialog from '@/components/role-permissions-dialog';
import SortableDateHeader from '@/components/sortable-date-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import { nextSortDirection, updateQuery } from '@/lib/query-string';
import { destroy, resend } from '@/routes/invitations';
import type {
    PendingFilters,
    PendingInvitation,
    Permission,
    RoleOption,
} from '@/types/members';
import type { Paginator } from '@/types/pagination';

type Props = {
    readonly pendingInvitations: Paginator<PendingInvitation>;
    readonly pendingFilters: PendingFilters;
    readonly roles: RoleOption[];
    readonly permissions: Permission[];
    readonly currentOrganization: { slug: string } | undefined;
};

export default function PendingInvitationsTable({
    pendingInvitations,
    pendingFilters,
    roles,
    permissions,
    currentOrganization,
}: Props) {
    const { submit: submitCancel } = useForm();
    const { submit: submitResend } = useForm();

    const [resending, setResending] = useState<PendingInvitation | null>(null);
    const [cancelling, setCancelling] = useState<PendingInvitation | null>(
        null,
    );

    const [search, setSearch] = useDebouncedValue(
        pendingFilters.search ?? '',
        (value) =>
            updateQuery({ pendingSearch: value || null }, 'pendingPage', [
                'pendingInvitations',
                'pendingFilters',
            ]),
    );

    const [invitedBy, setInvitedBy] = useDebouncedValue(
        pendingFilters.invitedBy ?? '',
        (value) =>
            updateQuery({ pendingInvitedBy: value || null }, 'pendingPage', [
                'pendingInvitations',
                'pendingFilters',
            ]),
    );

    function setRole(role: string) {
        updateQuery(
            { pendingRole: role === 'all' ? null : role },
            'pendingPage',
            ['pendingInvitations', 'pendingFilters'],
        );
    }

    function setStatus(status: string) {
        updateQuery(
            { pendingStatus: status === 'all' ? null : status },
            'pendingPage',
            ['pendingInvitations', 'pendingFilters'],
        );
    }

    function toggleSort() {
        updateQuery(
            { pendingSort: nextSortDirection(pendingFilters.sort) },
            'pendingPage',
            ['pendingInvitations', 'pendingFilters'],
        );
    }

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

    function resendInvitation(invitationId: number) {
        if (!currentOrganization) {
            return;
        }

        submitResend(
            'post',
            resend.url({
                organization: currentOrganization.slug,
                invitation: invitationId,
            }),
            { preserveScroll: true },
        );
    }

    return (
        <Card>
            <CardContent>
                <MembersFilterBar
                    searchValue={search}
                    onSearchChange={setSearch}
                    searchPlaceholder="Search by email"
                    roleValue={pendingFilters.role}
                    onRoleChange={setRole}
                    roles={roles}
                    invitedByValue={invitedBy}
                    onInvitedByChange={setInvitedBy}
                    statusValue={pendingFilters.status}
                    onStatusChange={setStatus}
                />

                {pendingInvitations.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No pending invitations match these filters.
                    </p>
                ) : (
                    <>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Email</TableHead>
                                    <TableHead>Role</TableHead>
                                    <TableHead>Invited by</TableHead>
                                    <SortableDateHeader
                                        direction={pendingFilters.sort}
                                        onToggle={toggleSort}
                                    />
                                    <TableHead>Status</TableHead>
                                    <TableHead />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {pendingInvitations.data.map((invitation) => (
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
                                        <TableCell>
                                            {invitation.status === 'pending' ? (
                                                <Tooltip>
                                                    <TooltipTrigger asChild>
                                                        <Badge variant="primary-soft">
                                                            Pending
                                                        </Badge>
                                                    </TooltipTrigger>
                                                    <TooltipContent side="right">
                                                        Expires{' '}
                                                        {invitation.expiresAt}
                                                    </TooltipContent>
                                                </Tooltip>
                                            ) : (
                                                <Badge variant="secondary">
                                                    Expired
                                                </Badge>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <DropdownMenu>
                                                <DropdownMenuTrigger asChild>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon-sm"
                                                        disabled={
                                                            !currentOrganization
                                                        }
                                                    >
                                                        <MoreHorizontal />
                                                        <span className="sr-only">
                                                            {`Open actions for ${invitation.email}`}
                                                        </span>
                                                    </Button>
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent align="end">
                                                    <DropdownMenuItem
                                                        onClick={() =>
                                                            setResending(
                                                                invitation,
                                                            )
                                                        }
                                                    >
                                                        <Send />
                                                        Resend invitation
                                                    </DropdownMenuItem>
                                                    <DropdownMenuItem
                                                        variant="destructive"
                                                        onClick={() =>
                                                            setCancelling(
                                                                invitation,
                                                            )
                                                        }
                                                    >
                                                        <Trash2 />
                                                        Cancel invitation
                                                    </DropdownMenuItem>
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                        <PaginationFooter
                            paginator={pendingInvitations}
                            only={['pendingInvitations']}
                        />
                        {resending && (
                            <ResendInvitationDialog
                                key={resending.id}
                                open
                                onOpenChange={(open) => {
                                    if (!open) {
                                        setResending(null);
                                    }
                                }}
                                email={resending.email}
                                onConfirm={() => {
                                    resendInvitation(resending.id);
                                    setResending(null);
                                }}
                            />
                        )}
                        {cancelling && (
                            <CancelInvitationDialog
                                key={cancelling.id}
                                open
                                onOpenChange={(open) => {
                                    if (!open) {
                                        setCancelling(null);
                                    }
                                }}
                                email={cancelling.email}
                                onConfirm={() => {
                                    cancelInvitation(cancelling.id);
                                    setCancelling(null);
                                }}
                            />
                        )}
                    </>
                )}
            </CardContent>
        </Card>
    );
}

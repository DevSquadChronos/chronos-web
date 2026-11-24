import { useForm } from '@inertiajs/react';
import { MoreHorizontal, Send, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import CancelInvitationDialog from '@/components/cancel-invitation-dialog';
import { localizePermissions } from '@/components/members/permission-copy';
import PaginationFooter from '@/components/pagination-footer';
import ResendInvitationDialog from '@/components/resend-invitation-dialog';
import RolePermissionsDialog from '@/components/role-permissions-dialog';
import SortableDateHeader from '@/components/sortable-date-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useFormat } from '@/lib/format';
import { nextSortDirection, updateQuery } from '@/lib/query-string';
import { destroy, resend } from '@/routes/invitations';
import type {
    PendingFilters,
    PendingInvitation,
    Permission,
} from '@/types/members';
import type { Paginator } from '@/types/pagination';

type Props = {
    readonly pendingInvitations: Paginator<PendingInvitation>;
    readonly pendingFilters: PendingFilters;
    readonly permissions: Permission[];
    readonly currentOrganization: { slug: string } | undefined;
};

export default function PendingInvitationsTable({
    pendingInvitations,
    pendingFilters,
    permissions,
    currentOrganization,
}: Props) {
    const { t } = useTranslation();
    const { date } = useFormat();
    const localizedPermissions = localizePermissions(permissions, (key) =>
        t(key),
    );
    const { submit: submitCancel } = useForm();
    const { submit: submitResend } = useForm();

    const [resending, setResending] = useState<PendingInvitation | null>(null);
    const [cancelling, setCancelling] = useState<PendingInvitation | null>(
        null,
    );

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
        <>
            <Table
                footer={
                    <PaginationFooter
                        paginator={pendingInvitations}
                        only={['pendingInvitations']}
                    />
                }
            >
                <TableHeader>
                    <TableRow>
                        <TableHead>{t('common.email')}</TableHead>
                        <TableHead>{t('common.role')}</TableHead>
                        <TableHead>{t('members.table.invitedBy')}</TableHead>
                        <SortableDateHeader
                            direction={pendingFilters.sort}
                            onToggle={toggleSort}
                        />
                        <TableHead>{t('common.status')}</TableHead>
                        <TableHead />
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {pendingInvitations.data.length === 0 ? (
                        <TableEmpty colSpan={6}>
                            {t('members.table.emptyPendingInvitations')}
                        </TableEmpty>
                    ) : (
                        pendingInvitations.data.map((invitation) => (
                            <TableRow key={invitation.id}>
                                <TableCell className="text-muted-foreground">
                                    {invitation.email}
                                </TableCell>
                                <TableCell>
                                    <RolePermissionsDialog
                                        role={invitation.role}
                                        permissionKeys={invitation.permissions}
                                        permissions={localizedPermissions}
                                    />
                                </TableCell>
                                <TableCell className="text-muted-foreground">
                                    {invitation.invitedBy}
                                </TableCell>
                                <TableCell className="text-muted-foreground">
                                    {date(invitation.createdAt, {
                                        dateStyle: 'medium',
                                    })}
                                </TableCell>
                                <TableCell>
                                    {invitation.status === 'pending' ? (
                                        <Tooltip>
                                            <TooltipTrigger asChild>
                                                <Badge variant="primary">
                                                    {t(
                                                        'members.status.pending',
                                                    )}
                                                </Badge>
                                            </TooltipTrigger>
                                            <TooltipContent side="right">
                                                {t('members.table.expiresOn', {
                                                    date: date(
                                                        invitation.expiresAt,
                                                        { dateStyle: 'medium' },
                                                    ),
                                                })}
                                            </TooltipContent>
                                        </Tooltip>
                                    ) : (
                                        <Badge variant="neutral">
                                            {t('members.status.expired')}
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
                                                disabled={!currentOrganization}
                                            >
                                                <MoreHorizontal />
                                                <span className="sr-only">
                                                    {t(
                                                        'members.rowActions.openFor',
                                                        {
                                                            name: invitation.email,
                                                        },
                                                    )}
                                                </span>
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem
                                                onClick={() =>
                                                    setResending(invitation)
                                                }
                                            >
                                                <Send />
                                                {t(
                                                    'members.rowActions.resendInvitation',
                                                )}
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                variant="destructive"
                                                onClick={() =>
                                                    setCancelling(invitation)
                                                }
                                            >
                                                <Trash2 />
                                                {t(
                                                    'members.rowActions.cancelInvitation',
                                                )}
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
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
    );
}

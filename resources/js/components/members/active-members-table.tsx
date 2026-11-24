import { Link, useForm } from '@inertiajs/react';
import {
    MoreHorizontal,
    ShieldCheck,
    UserRoundCheck,
    UserRoundX,
} from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import DeactivateMemberDialog from '@/components/deactivate-member-dialog';
import { localizePermissions } from '@/components/members/permission-copy';
import PaginationFooter from '@/components/pagination-footer';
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
import UserAvatar from '@/components/user-avatar';
import { useFormat } from '@/lib/format';
import { nextSortDirection, updateQuery } from '@/lib/query-string';
import { deactivate, reactivate, show } from '@/routes/members';
import type { Member, MembersFilters, Permission } from '@/types/members';
import type { Paginator } from '@/types/pagination';

type Props = {
    readonly members: Paginator<Member>;
    readonly membersFilters: MembersFilters;
    readonly permissions: Permission[];
    readonly currentOrganization: { slug: string; name: string } | undefined;
};

export default function ActiveMembersTable({
    members,
    membersFilters,
    permissions,
    currentOrganization,
}: Props) {
    const { t } = useTranslation();
    const { date } = useFormat();
    const localizedPermissions = localizePermissions(permissions, (key) =>
        t(key),
    );
    const { submit } = useForm();
    const [deactivating, setDeactivating] = useState<Member | null>(null);

    const showingDeactivated = membersFilters.status === 'deactivated';
    const showingAll = membersFilters.status === 'all';

    function toggleSort() {
        updateQuery(
            { membersSort: nextSortDirection(membersFilters.sort) },
            'membersPage',
            ['members', 'membersFilters'],
        );
    }

    function deactivateMember(userId: number) {
        if (!currentOrganization) {
            return;
        }

        submit(
            'post',
            deactivate.url({
                organization: currentOrganization.slug,
                user: userId,
            }),
            { preserveScroll: true },
        );
    }

    function reactivateMember(userId: number) {
        if (!currentOrganization) {
            return;
        }

        submit(
            'post',
            reactivate.url({
                organization: currentOrganization.slug,
                user: userId,
            }),
            { preserveScroll: true },
        );
    }

    const columnCount = showingDeactivated ? 6 : 5;

    return (
        <>
            <Table
                footer={
                    <PaginationFooter paginator={members} only={['members']} />
                }
            >
                <TableHeader>
                    <TableRow>
                        <TableHead>{t('common.name')}</TableHead>
                        <TableHead>{t('common.email')}</TableHead>
                        <TableHead>{t('common.role')}</TableHead>
                        <SortableDateHeader
                            direction={membersFilters.sort}
                            onToggle={toggleSort}
                        />
                        {showingDeactivated && (
                            <TableHead>
                                {t('members.status.deactivated')}
                            </TableHead>
                        )}
                        <TableHead className="w-9" />
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {members.data.length === 0 ? (
                        <TableEmpty colSpan={columnCount}>
                            {showingAll
                                ? t('members.table.emptyMembers')
                                : showingDeactivated
                                  ? t('members.table.emptyDeactivatedMembers')
                                  : t('members.table.emptyActiveMembers')}
                        </TableEmpty>
                    ) : (
                        members.data.map((member) => (
                            <TableRow key={member.id}>
                                <TableCell>
                                    <div className="flex items-center gap-3">
                                        <UserAvatar user={member} />
                                        {currentOrganization &&
                                        member.canView ? (
                                            <Link
                                                href={show.url({
                                                    organization:
                                                        currentOrganization.slug,
                                                    user: member.id,
                                                })}
                                                className="font-medium hover:underline"
                                            >
                                                {member.name}
                                            </Link>
                                        ) : (
                                            <span className="font-medium">
                                                {member.name}
                                            </span>
                                        )}
                                        {member.deactivatedAt && (
                                            <Badge variant="neutral">
                                                {t(
                                                    'members.status.deactivated',
                                                )}
                                            </Badge>
                                        )}
                                    </div>
                                </TableCell>
                                <TableCell className="text-muted-foreground">
                                    {member.email}
                                </TableCell>
                                <TableCell>
                                    <RolePermissionsDialog
                                        role={member.role}
                                        permissionKeys={member.permissions}
                                        permissions={localizedPermissions}
                                    />
                                </TableCell>
                                <TableCell className="text-muted-foreground">
                                    {date(member.joinedAt, {
                                        dateStyle: 'medium',
                                    })}
                                </TableCell>
                                {showingDeactivated && (
                                    <TableCell className="text-muted-foreground">
                                        {member.deactivatedAt &&
                                            date(member.deactivatedAt, {
                                                dateStyle: 'medium',
                                            })}
                                    </TableCell>
                                )}
                                <TableCell className="text-right">
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon-sm"
                                                disabled={
                                                    !currentOrganization ||
                                                    (!member.canView &&
                                                        !member.canDeactivate)
                                                }
                                            >
                                                <MoreHorizontal />
                                                <span className="sr-only">
                                                    {t(
                                                        'members.rowActions.openFor',
                                                        {
                                                            name: member.name,
                                                        },
                                                    )}
                                                </span>
                                            </Button>
                                        </DropdownMenuTrigger>
                                        {currentOrganization &&
                                            (member.canView ||
                                                member.canDeactivate) && (
                                                <DropdownMenuContent align="end">
                                                    {member.canView && (
                                                        <DropdownMenuItem
                                                            asChild
                                                        >
                                                            <Link
                                                                href={show.url({
                                                                    organization:
                                                                        currentOrganization.slug,
                                                                    user: member.id,
                                                                })}
                                                            >
                                                                <ShieldCheck />
                                                                {t(
                                                                    'members.rowActions.manageRolePermissions',
                                                                )}
                                                            </Link>
                                                        </DropdownMenuItem>
                                                    )}
                                                    {member.canDeactivate &&
                                                        (member.deactivatedAt ? (
                                                            <DropdownMenuItem
                                                                onSelect={() =>
                                                                    reactivateMember(
                                                                        member.id,
                                                                    )
                                                                }
                                                            >
                                                                <UserRoundCheck />
                                                                {t(
                                                                    'members.rowActions.reactivate',
                                                                )}
                                                            </DropdownMenuItem>
                                                        ) : (
                                                            <DropdownMenuItem
                                                                variant="destructive"
                                                                onSelect={() =>
                                                                    setDeactivating(
                                                                        member,
                                                                    )
                                                                }
                                                            >
                                                                <UserRoundX />
                                                                {t(
                                                                    'members.rowActions.deactivate',
                                                                )}
                                                            </DropdownMenuItem>
                                                        ))}
                                                </DropdownMenuContent>
                                            )}
                                    </DropdownMenu>
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>

            {deactivating && currentOrganization && (
                <DeactivateMemberDialog
                    key={deactivating.id}
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            setDeactivating(null);
                        }
                    }}
                    name={deactivating.name}
                    organizationName={currentOrganization.name}
                    onConfirm={() => {
                        deactivateMember(deactivating.id);
                        setDeactivating(null);
                    }}
                />
            )}
        </>
    );
}

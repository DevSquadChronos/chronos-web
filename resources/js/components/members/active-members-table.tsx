import { Link, useForm } from '@inertiajs/react';
import {
    MoreHorizontal,
    ShieldCheck,
    UserRoundCheck,
    UserRoundX,
} from 'lucide-react';
import { useState } from 'react';
import DeactivateMemberDialog from '@/components/deactivate-member-dialog';
import MembersFilterBar from '@/components/members/members-filter-bar';
import PaginationFooter from '@/components/pagination-footer';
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
import UserAvatar from '@/components/user-avatar';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import { nextSortDirection, updateQuery } from '@/lib/query-string';
import { deactivate, reactivate, show } from '@/routes/members';
import type {
    Member,
    MembersFilters,
    Permission,
    RoleOption,
} from '@/types/members';
import type { Paginator } from '@/types/pagination';

const STATUS_OPTIONS = [
    { value: 'active', label: 'Active' },
    { value: 'deactivated', label: 'Deactivated' },
] as const;

type Props = {
    readonly members: Paginator<Member>;
    readonly membersFilters: MembersFilters;
    readonly roles: RoleOption[];
    readonly permissions: Permission[];
    readonly currentOrganization: { slug: string; name: string } | undefined;
};

export default function ActiveMembersTable({
    members,
    membersFilters,
    roles,
    permissions,
    currentOrganization,
}: Props) {
    const { submit } = useForm();
    const [deactivating, setDeactivating] = useState<Member | null>(null);

    const showingDeactivated = membersFilters.status === 'deactivated';

    const [search, setSearch] = useDebouncedValue(
        membersFilters.search ?? '',
        (value) =>
            updateQuery({ membersSearch: value || null }, 'membersPage', [
                'members',
                'membersFilters',
            ]),
    );

    function setRole(role: string) {
        updateQuery(
            { membersRole: role === 'all' ? null : role },
            'membersPage',
            ['members', 'membersFilters'],
        );
    }

    function setStatus(status: string) {
        updateQuery(
            { membersStatus: status === 'active' ? null : status },
            'membersPage',
            ['members', 'membersFilters'],
        );
    }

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

    return (
        <Card>
            <CardContent>
                <MembersFilterBar
                    searchValue={search}
                    onSearchChange={setSearch}
                    searchPlaceholder="Search by name or email"
                    roleValue={membersFilters.role}
                    onRoleChange={setRole}
                    roles={roles}
                    statusValue={membersFilters.status}
                    onStatusChange={setStatus}
                    statusOptions={STATUS_OPTIONS}
                    statusIncludesAll={false}
                />

                {members.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {showingDeactivated
                            ? 'No deactivated members match these filters.'
                            : 'No active members match these filters.'}
                    </p>
                ) : (
                    <>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Email</TableHead>
                                    <TableHead>Role</TableHead>
                                    <SortableDateHeader
                                        direction={membersFilters.sort}
                                        onToggle={toggleSort}
                                    />
                                    {showingDeactivated && (
                                        <TableHead>Deactivated</TableHead>
                                    )}
                                    <TableHead className="w-9" />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {members.data.map((member) => (
                                    <TableRow key={member.id}>
                                        <TableCell>
                                            <div className="flex items-center gap-3">
                                                <UserAvatar user={member} />
                                                <span className="font-medium">
                                                    {member.name}
                                                </span>
                                                {member.deactivatedAt && (
                                                    <Badge variant="secondary">
                                                        Deactivated
                                                    </Badge>
                                                )}
                                            </div>
                                        </TableCell>
                                        <TableCell>{member.email}</TableCell>
                                        <TableCell>
                                            <RolePermissionsDialog
                                                role={member.role}
                                                permissionKeys={
                                                    member.permissions
                                                }
                                                permissions={permissions}
                                            />
                                        </TableCell>
                                        <TableCell>{member.joinedAt}</TableCell>
                                        {showingDeactivated && (
                                            <TableCell>
                                                {member.deactivatedAt}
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
                                                            {`Open actions for ${member.name}`}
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
                                                                        href={show.url(
                                                                            {
                                                                                organization:
                                                                                    currentOrganization.slug,
                                                                                user: member.id,
                                                                            },
                                                                        )}
                                                                    >
                                                                        <ShieldCheck />
                                                                        Manage
                                                                        role &
                                                                        permissions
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
                                                                        Reactivate
                                                                        member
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
                                                                        Deactivate
                                                                        member
                                                                    </DropdownMenuItem>
                                                                ))}
                                                        </DropdownMenuContent>
                                                    )}
                                            </DropdownMenu>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                        <PaginationFooter
                            paginator={members}
                            only={['members']}
                        />
                    </>
                )}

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
            </CardContent>
        </Card>
    );
}

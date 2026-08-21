import { Link } from '@inertiajs/react';
import { MoreHorizontal, ShieldCheck } from 'lucide-react';
import MembersFilterBar from '@/components/members/members-filter-bar';
import PaginationFooter from '@/components/pagination-footer';
import RolePermissionsDialog from '@/components/role-permissions-dialog';
import SortableDateHeader from '@/components/sortable-date-header';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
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
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import { useInitials } from '@/hooks/use-initials';
import { nextSortDirection, updateQuery } from '@/lib/query-string';
import { show } from '@/routes/members';
import type {
    Member,
    MembersFilters,
    Permission,
    RoleOption,
} from '@/types/members';
import type { Paginator } from '@/types/pagination';

type Props = {
    readonly members: Paginator<Member>;
    readonly membersFilters: MembersFilters;
    readonly roles: RoleOption[];
    readonly permissions: Permission[];
    readonly currentOrganization: { slug: string } | undefined;
};

export default function ActiveMembersTable({
    members,
    membersFilters,
    roles,
    permissions,
    currentOrganization,
}: Props) {
    const getInitials = useInitials();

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

    function toggleSort() {
        updateQuery(
            { membersSort: nextSortDirection(membersFilters.sort) },
            'membersPage',
            ['members', 'membersFilters'],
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
                />

                {members.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No active members match these filters.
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
                                    <TableHead className="w-9" />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {members.data.map((member) => (
                                    <TableRow key={member.id}>
                                        <TableCell>
                                            <div className="flex items-center gap-3">
                                                <Avatar size="sm">
                                                    <AvatarFallback>
                                                        {getInitials(
                                                            member.name,
                                                        )}
                                                    </AvatarFallback>
                                                </Avatar>
                                                <span className="font-medium">
                                                    {member.name}
                                                </span>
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
                                        <TableCell className="text-right">
                                            <DropdownMenu>
                                                <DropdownMenuTrigger asChild>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon-sm"
                                                        disabled={
                                                            !currentOrganization ||
                                                            !member.canView
                                                        }
                                                    >
                                                        <MoreHorizontal />
                                                        <span className="sr-only">
                                                            {`Open actions for ${member.name}`}
                                                        </span>
                                                    </Button>
                                                </DropdownMenuTrigger>
                                                {currentOrganization &&
                                                    member.canView && (
                                                        <DropdownMenuContent align="end">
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
                                                                    Manage role
                                                                    &
                                                                    permissions
                                                                </Link>
                                                            </DropdownMenuItem>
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
            </CardContent>
        </Card>
    );
}

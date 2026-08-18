import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    MoreHorizontal,
    ShieldCheck,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { MouseEvent } from 'react';
import CancelInvitationDialog from '@/components/cancel-invitation-dialog';
import InviteMemberDialog from '@/components/invite-member-dialog';
import RolePermissionsDialog from '@/components/role-permissions-dialog';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Pagination,
    PaginationContent,
    PaginationEllipsis,
    PaginationItem,
    PaginationLink,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useInitials } from '@/hooks/use-initials';
import { destroy } from '@/routes/invitations';
import { show } from '@/routes/members';
import type { Organization } from '@/types';
import type { Paginator } from '@/types/pagination';

type SortDirection = 'asc' | 'desc' | null;

type Member = {
    id: number;
    name: string;
    email: string;
    role: string;
    permissions: string[];
    canView: boolean;
    joinedAt: string;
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

type MembersFilters = {
    search: string | null;
    role: string | null;
    sort: SortDirection;
};

type PendingFilters = {
    search: string | null;
    role: string | null;
    invitedBy: string | null;
    sort: SortDirection;
};

type Props = {
    readonly members: Paginator<Member>;
    readonly membersFilters: MembersFilters;
    readonly pendingInvitations: Paginator<PendingInvitation>;
    readonly pendingFilters: PendingFilters;
    readonly roles: RoleOption[];
    readonly permissions: Permission[];
    readonly canCreateRole: boolean;
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

function updateQuery(
    updates: Record<string, string | null>,
    resetPageKey: string,
    only: string[],
) {
    const params = new URLSearchParams(window.location.search);

    Object.entries(updates).forEach(([key, value]) => {
        if (value) {
            params.set(key, value);
        } else {
            params.delete(key);
        }
    });

    params.delete(resetPageKey);

    router.get(window.location.pathname, Object.fromEntries(params), {
        only,
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function nextSortDirection(current: SortDirection): SortDirection {
    if (current === null) {
        return 'desc';
    }

    if (current === 'desc') {
        return 'asc';
    }

    return null;
}

function SortableDateHeader({
    direction,
    onToggle,
}: {
    readonly direction: SortDirection;
    readonly onToggle: () => void;
}) {
    const Icon =
        direction === 'asc'
            ? ArrowUp
            : direction === 'desc'
              ? ArrowDown
              : ArrowUpDown;

    return (
        <TableHead>
            <button
                type="button"
                onClick={onToggle}
                className="inline-flex items-center gap-1.5 hover:text-foreground"
            >
                Date
                <Icon
                    className={
                        direction
                            ? 'size-3.5'
                            : 'size-3.5 text-muted-foreground/50'
                    }
                />
            </button>
        </TableHead>
    );
}

export default function Members({
    members,
    membersFilters,
    pendingInvitations,
    pendingFilters,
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
    const getInitials = useInitials();

    const [membersSearch, setMembersSearch] = useState(
        membersFilters.search ?? '',
    );
    const [pendingSearch, setPendingSearch] = useState(
        pendingFilters.search ?? '',
    );
    const [pendingInvitedBy, setPendingInvitedBy] = useState(
        pendingFilters.invitedBy ?? '',
    );
    const membersSearchMounted = useRef(false);
    const pendingSearchMounted = useRef(false);
    const pendingInvitedByMounted = useRef(false);

    useEffect(() => {
        if (!membersSearchMounted.current) {
            membersSearchMounted.current = true;

            return;
        }

        const timeout = setTimeout(() => {
            updateQuery(
                { membersSearch: membersSearch || null },
                'membersPage',
                ['members', 'membersFilters'],
            );
        }, 400);

        return () => clearTimeout(timeout);
    }, [membersSearch]);

    useEffect(() => {
        if (!pendingSearchMounted.current) {
            pendingSearchMounted.current = true;

            return;
        }

        const timeout = setTimeout(() => {
            updateQuery(
                { pendingSearch: pendingSearch || null },
                'pendingPage',
                ['pendingInvitations', 'pendingFilters'],
            );
        }, 400);

        return () => clearTimeout(timeout);
    }, [pendingSearch]);

    useEffect(() => {
        if (!pendingInvitedByMounted.current) {
            pendingInvitedByMounted.current = true;

            return;
        }

        const timeout = setTimeout(() => {
            updateQuery(
                { pendingInvitedBy: pendingInvitedBy || null },
                'pendingPage',
                ['pendingInvitations', 'pendingFilters'],
            );
        }, 400);

        return () => clearTimeout(timeout);
    }, [pendingInvitedBy]);

    function setMembersRole(role: string) {
        updateQuery(
            { membersRole: role === 'all' ? null : role },
            'membersPage',
            ['members', 'membersFilters'],
        );
    }

    function setPendingRole(role: string) {
        updateQuery(
            { pendingRole: role === 'all' ? null : role },
            'pendingPage',
            ['pendingInvitations', 'pendingFilters'],
        );
    }

    function toggleMembersSort() {
        updateQuery(
            { membersSort: nextSortDirection(membersFilters.sort) },
            'membersPage',
            ['members', 'membersFilters'],
        );
    }

    function togglePendingSort() {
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

            <Tabs defaultValue="active">
                <TabsList>
                    <TabsTrigger value="active">
                        Active
                        <TabCount count={members.total} />
                    </TabsTrigger>
                    <TabsTrigger value="pending">
                        Pending
                        <TabCount count={pendingInvitations.total} />
                    </TabsTrigger>
                </TabsList>

                <TabsContent value="active">
                    <Card>
                        <CardContent>
                            <div className="mb-4 flex flex-wrap items-center gap-2">
                                <Input
                                    placeholder="Search by name or email"
                                    value={membersSearch}
                                    onChange={(event) =>
                                        setMembersSearch(event.target.value)
                                    }
                                    className="max-w-xs"
                                />
                                <Select
                                    value={membersFilters.role ?? 'all'}
                                    onValueChange={setMembersRole}
                                >
                                    <SelectTrigger className="w-44">
                                        <SelectValue placeholder="All roles" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All roles
                                        </SelectItem>
                                        {roles.map((role) => (
                                            <SelectItem
                                                key={role.value}
                                                value={role.value}
                                            >
                                                {role.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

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
                                                    direction={
                                                        membersFilters.sort
                                                    }
                                                    onToggle={toggleMembersSort}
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
                                                    <TableCell>
                                                        {member.email}
                                                    </TableCell>
                                                    <TableCell>
                                                        <RolePermissionsDialog
                                                            role={member.role}
                                                            permissionKeys={
                                                                member.permissions
                                                            }
                                                            permissions={
                                                                permissions
                                                            }
                                                        />
                                                    </TableCell>
                                                    <TableCell>
                                                        {member.joinedAt}
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        <DropdownMenu>
                                                            <DropdownMenuTrigger
                                                                asChild
                                                            >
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
                                                                                Manage
                                                                                role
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
                </TabsContent>

                <TabsContent value="pending">
                    <Card>
                        <CardContent>
                            <div className="mb-4 flex flex-wrap items-center gap-2">
                                <Input
                                    placeholder="Search by email"
                                    value={pendingSearch}
                                    onChange={(event) =>
                                        setPendingSearch(event.target.value)
                                    }
                                    className="max-w-xs"
                                />
                                <Select
                                    value={pendingFilters.role ?? 'all'}
                                    onValueChange={setPendingRole}
                                >
                                    <SelectTrigger className="w-44">
                                        <SelectValue placeholder="All roles" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All roles
                                        </SelectItem>
                                        {roles.map((role) => (
                                            <SelectItem
                                                key={role.value}
                                                value={role.value}
                                            >
                                                {role.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Input
                                    placeholder="Invited by"
                                    value={pendingInvitedBy}
                                    onChange={(event) =>
                                        setPendingInvitedBy(event.target.value)
                                    }
                                    className="max-w-xs"
                                />
                            </div>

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
                                                <TableHead>
                                                    Invited by
                                                </TableHead>
                                                <SortableDateHeader
                                                    direction={
                                                        pendingFilters.sort
                                                    }
                                                    onToggle={togglePendingSort}
                                                />
                                                <TableHead />
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {pendingInvitations.data.map(
                                                (invitation) => (
                                                    <TableRow
                                                        key={invitation.id}
                                                    >
                                                        <TableCell>
                                                            {invitation.email}
                                                        </TableCell>
                                                        <TableCell>
                                                            <RolePermissionsDialog
                                                                role={
                                                                    invitation.role
                                                                }
                                                                permissionKeys={
                                                                    invitation.permissions
                                                                }
                                                                permissions={
                                                                    permissions
                                                                }
                                                            />
                                                        </TableCell>
                                                        <TableCell>
                                                            {
                                                                invitation.invitedBy
                                                            }
                                                        </TableCell>
                                                        <TableCell>
                                                            {
                                                                invitation.createdAt
                                                            }
                                                        </TableCell>
                                                        <TableCell className="text-right">
                                                            <CancelInvitationDialog
                                                                email={
                                                                    invitation.email
                                                                }
                                                                onConfirm={() =>
                                                                    cancelInvitation(
                                                                        invitation.id,
                                                                    )
                                                                }
                                                            />
                                                        </TableCell>
                                                    </TableRow>
                                                ),
                                            )}
                                        </TableBody>
                                    </Table>
                                    <PaginationFooter
                                        paginator={pendingInvitations}
                                        only={['pendingInvitations']}
                                    />
                                </>
                            )}
                        </CardContent>
                    </Card>
                </TabsContent>
            </Tabs>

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

function TabCount({ count }: { readonly count: number }) {
    return (
        <span className="ml-1 rounded-full bg-muted-foreground/15 px-1.5 py-0.5 text-xs font-medium tabular-nums">
            {count}
        </span>
    );
}

function PaginationFooter({
    paginator,
    only,
}: {
    readonly paginator: Paginator<unknown>;
    readonly only: string[];
}) {
    if (paginator.last_page <= 1) {
        return null;
    }

    function goTo(event: MouseEvent, url: string | null) {
        event.preventDefault();

        if (!url) {
            return;
        }

        router.visit(url, { only, preserveScroll: true, preserveState: true });
    }

    return (
        <div className="mt-4 flex items-center justify-between">
            <p className="text-sm text-muted-foreground">
                Showing {paginator.from ?? 0}–{paginator.to ?? 0} of{' '}
                {paginator.total}
            </p>
            <Pagination className="mx-0 w-fit">
                <PaginationContent>
                    {paginator.links.map((link, index) => {
                        if (link.label.includes('Previous')) {
                            return (
                                <PaginationItem key="previous">
                                    <PaginationPrevious
                                        href={link.url ?? '#'}
                                        aria-disabled={!link.url}
                                        className={
                                            link.url
                                                ? undefined
                                                : 'pointer-events-none opacity-50'
                                        }
                                        onClick={(event) =>
                                            goTo(event, link.url)
                                        }
                                    />
                                </PaginationItem>
                            );
                        }

                        if (link.label.includes('Next')) {
                            return (
                                <PaginationItem key="next">
                                    <PaginationNext
                                        href={link.url ?? '#'}
                                        aria-disabled={!link.url}
                                        className={
                                            link.url
                                                ? undefined
                                                : 'pointer-events-none opacity-50'
                                        }
                                        onClick={(event) =>
                                            goTo(event, link.url)
                                        }
                                    />
                                </PaginationItem>
                            );
                        }

                        if (link.label === '...') {
                            return (
                                <PaginationItem key={`ellipsis-${index}`}>
                                    <PaginationEllipsis />
                                </PaginationItem>
                            );
                        }

                        return (
                            <PaginationItem key={`page-${link.label}`}>
                                <PaginationLink
                                    href={link.url ?? '#'}
                                    isActive={link.active}
                                    onClick={(event) => goTo(event, link.url)}
                                >
                                    {link.label}
                                </PaginationLink>
                            </PaginationItem>
                        );
                    })}
                </PaginationContent>
            </Pagination>
        </div>
    );
}

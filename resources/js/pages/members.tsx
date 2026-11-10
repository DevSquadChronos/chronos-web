import { Head, usePage } from '@inertiajs/react';
import { UserRoundPlus } from 'lucide-react';
import { useState } from 'react';
import InviteMemberSheet from '@/components/invite-member-sheet';
import ActiveMembersTable from '@/components/members/active-members-table';
import AllowedDomainsTab from '@/components/members/allowed-domains-tab';
import MembersFilterBar from '@/components/members/members-filter-bar';
import PendingInvitationsTable from '@/components/members/pending-invitations-table';
import PageHeader from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import { updateQuery } from '@/lib/query-string';
import type { Organization } from '@/types';
import type {
    AllowedDomain,
    Member,
    MembersFilters,
    PendingFilters,
    PendingInvitation,
    Permission,
    RoleOption,
} from '@/types/members';
import type { Paginator } from '@/types/pagination';

type MembersTab = 'all' | 'active' | 'deactivated' | 'pending' | 'domains';

const memberStatusTabs: readonly Extract<
    MembersTab,
    'all' | 'active' | 'deactivated'
>[] = ['all', 'active', 'deactivated'];

const SEGMENT_LIST_CLASSES =
    'h-[42px]! gap-0.5 overflow-hidden rounded-2xl border border-input bg-card p-1 dark:border-input dark:bg-card';
const SEGMENT_TRIGGER_CLASSES =
    'h-8 flex-none rounded-lg px-3 py-0 text-[13px]/[13px] font-medium text-muted-foreground shadow-none hover:bg-transparent hover:text-foreground dark:text-muted-foreground dark:hover:text-foreground data-[state=active]:bg-segment data-[state=active]:font-semibold data-[state=active]:text-white data-[state=active]:shadow-none data-[state=active]:hover:text-white dark:data-[state=active]:bg-segment dark:data-[state=active]:text-white';

type Props = {
    readonly members: Paginator<Member>;
    readonly membersFilters: MembersFilters;
    readonly pendingInvitations: Paginator<PendingInvitation>;
    readonly pendingFilters: PendingFilters;
    readonly roles: RoleOption[];
    readonly invitableRoles: RoleOption[];
    readonly permissions: Permission[];
    readonly canCreateRole: boolean;
    readonly allowedDomains: AllowedDomain[];
    readonly selfJoinRoles: RoleOption[];
    readonly canManageAllowedDomains: boolean;
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function Members({
    members,
    membersFilters,
    pendingInvitations,
    pendingFilters,
    roles,
    invitableRoles,
    permissions,
    canCreateRole,
    allowedDomains,
    selfJoinRoles,
    canManageAllowedDomains,
}: Props) {
    const [inviteOpen, setInviteOpen] = useState(false);
    const [tab, setTab] = useState<MembersTab>(membersFilters.status);
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    function handleTabChange(value: string) {
        const nextTab = value as MembersTab;
        setTab(nextTab);

        if ((memberStatusTabs as readonly string[]).includes(nextTab)) {
            updateQuery(
                {
                    membersStatus:
                        nextTab === 'all'
                            ? null
                            : (nextTab as 'active' | 'deactivated'),
                },
                'membersPage',
                ['members', 'membersFilters'],
            );
        }
    }

    const [membersSearch, setMembersSearch] = useDebouncedValue(
        membersFilters.search ?? '',
        (value) =>
            updateQuery({ membersSearch: value || null }, 'membersPage', [
                'members',
                'membersFilters',
            ]),
    );

    function setMembersRole(role: string) {
        updateQuery(
            { membersRole: role === 'all' ? null : role },
            'membersPage',
            ['members', 'membersFilters'],
        );
    }

    const [pendingSearch, setPendingSearch] = useDebouncedValue(
        pendingFilters.search ?? '',
        (value) =>
            updateQuery({ pendingSearch: value || null }, 'pendingPage', [
                'pendingInvitations',
                'pendingFilters',
            ]),
    );

    function setPendingRole(role: string) {
        updateQuery(
            { pendingRole: role === 'all' ? null : role },
            'pendingPage',
            ['pendingInvitations', 'pendingFilters'],
        );
    }

    function setPendingStatus(status: string) {
        updateQuery(
            { pendingStatus: status === 'all' ? null : status },
            'pendingPage',
            ['pendingInvitations', 'pendingFilters'],
        );
    }

    const membersTable = (
        <ActiveMembersTable
            members={members}
            membersFilters={membersFilters}
            permissions={permissions}
            currentOrganization={currentOrganization}
        />
    );

    return (
        <>
            <Head title="Members" />

            <PageHeader
                title="Members"
                description="People in your organization, and invitations waiting to be accepted."
                actions={
                    <Button size="sm" onClick={() => setInviteOpen(true)}>
                        <UserRoundPlus />
                        Invite Members
                    </Button>
                }
            />

            <Tabs value={tab} onValueChange={handleTabChange} className="gap-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <TabsList className={SEGMENT_LIST_CLASSES}>
                        <TabsTrigger
                            value="all"
                            className={SEGMENT_TRIGGER_CLASSES}
                        >
                            All
                        </TabsTrigger>
                        <TabsTrigger
                            value="active"
                            className={SEGMENT_TRIGGER_CLASSES}
                        >
                            Active
                        </TabsTrigger>
                        <TabsTrigger
                            value="pending"
                            className={SEGMENT_TRIGGER_CLASSES}
                        >
                            Pending
                        </TabsTrigger>
                        <TabsTrigger
                            value="deactivated"
                            className={SEGMENT_TRIGGER_CLASSES}
                        >
                            Deactivated
                        </TabsTrigger>
                        {canManageAllowedDomains && (
                            <TabsTrigger
                                value="domains"
                                className={SEGMENT_TRIGGER_CLASSES}
                            >
                                Self-join
                            </TabsTrigger>
                        )}
                    </TabsList>

                    {tab === 'pending' ? (
                        <MembersFilterBar
                            searchValue={pendingSearch}
                            onSearchChange={setPendingSearch}
                            searchPlaceholder="Search by email or invited by"
                            roleValue={pendingFilters.role}
                            onRoleChange={setPendingRole}
                            roles={roles}
                            statusValue={pendingFilters.status}
                            onStatusChange={setPendingStatus}
                        />
                    ) : (
                        tab !== 'domains' && (
                            <MembersFilterBar
                                searchValue={membersSearch}
                                onSearchChange={setMembersSearch}
                                searchPlaceholder="Search by name or email"
                                roleValue={membersFilters.role}
                                onRoleChange={setMembersRole}
                                roles={roles}
                            />
                        )
                    )}
                </div>

                <TabsContent value="all">{membersTable}</TabsContent>
                <TabsContent value="active">{membersTable}</TabsContent>
                <TabsContent value="deactivated">{membersTable}</TabsContent>

                <TabsContent value="pending">
                    <PendingInvitationsTable
                        pendingInvitations={pendingInvitations}
                        pendingFilters={pendingFilters}
                        permissions={permissions}
                        currentOrganization={currentOrganization}
                    />
                </TabsContent>
                {canManageAllowedDomains && currentOrganization && (
                    <TabsContent value="domains">
                        <AllowedDomainsTab
                            allowedDomains={allowedDomains}
                            selfJoinRoles={selfJoinRoles}
                            permissions={permissions}
                            canCreateRole={canCreateRole}
                            organizationSlug={currentOrganization.slug}
                        />
                    </TabsContent>
                )}
            </Tabs>

            {currentOrganization && (
                <InviteMemberSheet
                    open={inviteOpen}
                    onOpenChange={setInviteOpen}
                    organization={{ slug: currentOrganization.slug }}
                    roles={invitableRoles}
                    permissions={permissions}
                    canCreateRole={canCreateRole}
                />
            )}
        </>
    );
}

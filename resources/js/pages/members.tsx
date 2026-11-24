import { Head, usePage } from '@inertiajs/react';
import { UserRoundPlus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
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
    const { t } = useTranslation();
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
            <Head title={t('members.title')} />

            <PageHeader
                title={t('members.title')}
                description={t('members.description')}
                actions={
                    <Button size="sm" onClick={() => setInviteOpen(true)}>
                        <UserRoundPlus />
                        {t('members.inviteButton')}
                    </Button>
                }
            />

            <Tabs value={tab} onValueChange={handleTabChange} className="gap-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <TabsList variant="segment">
                        <TabsTrigger value="all">{t('common.all')}</TabsTrigger>
                        <TabsTrigger value="active">
                            {t('members.tabs.active')}
                        </TabsTrigger>
                        <TabsTrigger value="pending">
                            {t('members.tabs.pending')}
                        </TabsTrigger>
                        <TabsTrigger value="deactivated">
                            {t('members.tabs.deactivated')}
                        </TabsTrigger>
                        {canManageAllowedDomains && (
                            <TabsTrigger value="domains">
                                {t('members.tabs.selfJoin')}
                            </TabsTrigger>
                        )}
                    </TabsList>

                    {tab === 'pending' ? (
                        <MembersFilterBar
                            searchValue={pendingSearch}
                            onSearchChange={setPendingSearch}
                            searchPlaceholder={t(
                                'members.filters.searchPending',
                            )}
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
                                searchPlaceholder={t(
                                    'members.filters.searchMembers',
                                )}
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

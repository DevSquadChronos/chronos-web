import { Head, usePage } from '@inertiajs/react';
import { UserRoundPlus } from 'lucide-react';
import { useState } from 'react';
import InviteMemberDialog from '@/components/invite-member-dialog';
import ActiveMembersTable from '@/components/members/active-members-table';
import AllowedDomainsTab from '@/components/members/allowed-domains-tab';
import PendingInvitationsTable from '@/components/members/pending-invitations-table';
import TabCount from '@/components/tab-count';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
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
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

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
                    <UserRoundPlus />
                    Invite member
                </Button>
            </div>

            <Tabs defaultValue="active">
                <TabsList>
                    <TabsTrigger value="active">
                        {membersFilters.status === 'deactivated'
                            ? 'Deactivated'
                            : 'Active'}
                        <TabCount count={members.total} />
                    </TabsTrigger>
                    <TabsTrigger value="pending">
                        Pending
                        <TabCount count={pendingInvitations.total} />
                    </TabsTrigger>
                    {canManageAllowedDomains && (
                        <TabsTrigger value="domains">
                            Self-join
                            <TabCount count={allowedDomains.length} />
                        </TabsTrigger>
                    )}
                </TabsList>

                <TabsContent value="active">
                    <ActiveMembersTable
                        members={members}
                        membersFilters={membersFilters}
                        roles={roles}
                        permissions={permissions}
                        currentOrganization={currentOrganization}
                    />
                </TabsContent>

                <TabsContent value="pending">
                    <PendingInvitationsTable
                        pendingInvitations={pendingInvitations}
                        pendingFilters={pendingFilters}
                        roles={roles}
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
                <InviteMemberDialog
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

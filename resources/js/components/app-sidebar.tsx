'use client';

import { usePage } from '@inertiajs/react';
import {
    ClipboardList,
    FolderKanban,
    LayoutGrid,
    Lock,
    Settings,
    Users,
} from 'lucide-react';
import * as React from 'react';

import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { OrganizationSwitcher } from '@/components/organization-switcher';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarRail,
} from '@/components/ui/sidebar';
import dashboard from '@/routes/dashboard';
import { index as membersIndex } from '@/routes/members';
import {
    dangerZone,
    edit as organizationSettings,
} from '@/routes/organization';
import { index as projectsIndex } from '@/routes/projects';
import { index as rolesIndex } from '@/routes/roles';
import { index as taskTemplatesIndex } from '@/routes/task-templates';
import type { Organization } from '@/types';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
    can: {
        organization: {
            manageRoles: boolean;
            manageMembers: boolean;
            manageProjects: boolean;
            manageOrganization: boolean;
            deleteOrganization: boolean;
        };
    };
};

export function AppSidebar({ ...props }: React.ComponentProps<typeof Sidebar>) {
    const { organizations, currentOrganizationId, can } =
        usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    const navMain = currentOrganization
        ? [
              {
                  title: 'Dashboard',
                  url: dashboard.index({
                      organization: currentOrganization.slug,
                  }).url,
                  icon: LayoutGrid,
              },
              ...(can.organization.manageRoles
                  ? [
                        {
                            title: 'Roles',
                            url: rolesIndex({
                                organization: currentOrganization.slug,
                            }).url,
                            icon: Lock,
                        },
                    ]
                  : []),
              ...(can.organization.manageMembers
                  ? [
                        {
                            title: 'Members',
                            url: membersIndex({
                                organization: currentOrganization.slug,
                            }).url,
                            icon: Users,
                        },
                    ]
                  : []),
              ...(can.organization.manageProjects
                  ? [
                        {
                            title: 'Projects',
                            url: projectsIndex({
                                organization: currentOrganization.slug,
                            }).url,
                            icon: FolderKanban,
                        },
                    ]
                  : []),
              ...(can.organization.manageProjects
                  ? [
                        {
                            title: 'Task Templates',
                            url: taskTemplatesIndex({
                                organization: currentOrganization.slug,
                            }).url,
                            icon: ClipboardList,
                        },
                    ]
                  : []),
              ...(can.organization.manageOrganization ||
              can.organization.deleteOrganization
                  ? [
                        {
                            title: 'Settings',
                            url: can.organization.manageOrganization
                                ? organizationSettings({
                                      organization: currentOrganization.slug,
                                  }).url
                                : dangerZone({
                                      organization: currentOrganization.slug,
                                  }).url,
                            icon: Settings,
                        },
                    ]
                  : []),
          ]
        : [];

    return (
        <Sidebar collapsible="icon" {...props}>
            <SidebarHeader>
                <AppLogo
                    variant="colored"
                    size="sm"
                    className="px-2 pt-1 pb-2 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:gap-0 group-data-[collapsible=icon]:pt-0 group-data-[collapsible=icon]:pb-0 group-data-[collapsible=icon]:[&>span]:hidden"
                />
                <OrganizationSwitcher
                    organizations={organizations}
                    currentOrganizationId={currentOrganizationId}
                />
            </SidebarHeader>
            <SidebarContent>
                <NavMain items={navMain} />
            </SidebarContent>
            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
            <SidebarRail />
        </Sidebar>
    );
}

'use client';

import { usePage } from '@inertiajs/react';
import {
    ClipboardList,
    Clock,
    FolderClosed,
    LayoutDashboard,
    Lock,
    MonitorPlay,
    Settings,
    UsersRound,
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
    SidebarSeparator,
    SidebarTrigger,
} from '@/components/ui/sidebar';
import dashboard from '@/routes/dashboard';
import { index as integrationsIndex } from '@/routes/integrations';
import { index as membersIndex } from '@/routes/members';
import {
    dangerZone,
    edit as organizationSettings,
} from '@/routes/organization';
import { index as projectsIndex } from '@/routes/projects';
import { index as rolesIndex } from '@/routes/roles';
import { index as screencastsIndex } from '@/routes/screencasts';
import { index as taskTemplatesIndex } from '@/routes/task-templates';
import { edit as editTime } from '@/routes/time';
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
            manageIntegrations: boolean;
        };
    };
};

export function AppSidebar({ ...props }: React.ComponentProps<typeof Sidebar>) {
    const { organizations, currentOrganizationId, can } =
        usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    const settingsHome = can.organization.manageOrganization
        ? organizationSettings
        : can.organization.deleteOrganization
          ? dangerZone
          : integrationsIndex;

    const navMain = currentOrganization
        ? [
              {
                  title: 'Dashboard',
                  url: dashboard.index({
                      organization: currentOrganization.slug,
                  }).url,
                  icon: LayoutDashboard,
              },
              {
                  title: 'Edit Time',
                  url: editTime({
                      organization: currentOrganization.slug,
                  }).url,
                  icon: Clock,
              },
              {
                  title: 'Screencasts',
                  url: screencastsIndex({
                      organization: currentOrganization.slug,
                  }).url,
                  icon: MonitorPlay,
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
                            icon: UsersRound,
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
                            icon: FolderClosed,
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
          ]
        : [];

    const navSecondary = currentOrganization
        ? [
              ...(can.organization.manageOrganization ||
              can.organization.deleteOrganization ||
              can.organization.manageIntegrations
                  ? [
                        {
                            title: 'Settings',
                            url: settingsHome({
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
            <SidebarHeader className="gap-4 pt-4">
                <div className="group/logo relative flex items-center justify-between px-2 py-3 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:py-0">
                    <AppLogo
                        variant="colored"
                        size="sm"
                        className="gap-2 transition-opacity group-data-[collapsible=icon]:gap-0 group-data-[collapsible=icon]:group-hover/logo:opacity-0 dark:hidden group-data-[collapsible=icon]:[&>span]:hidden"
                    />
                    <AppLogo
                        variant="white"
                        size="sm"
                        className="hidden gap-2 transition-opacity group-data-[collapsible=icon]:gap-0 group-data-[collapsible=icon]:group-hover/logo:opacity-0 dark:flex group-data-[collapsible=icon]:[&>span]:hidden"
                    />
                    <SidebarTrigger className="group-data-[collapsible=icon]:absolute group-data-[collapsible=icon]:inset-0 group-data-[collapsible=icon]:m-auto group-data-[collapsible=icon]:opacity-0 group-data-[collapsible=icon]:transition-opacity group-data-[collapsible=icon]:group-hover/logo:opacity-100" />
                </div>
                <OrganizationSwitcher
                    organizations={organizations}
                    currentOrganizationId={currentOrganizationId}
                />
            </SidebarHeader>
            <SidebarContent className="mt-2">
                <NavMain items={navMain} />
            </SidebarContent>
            <SidebarFooter className="gap-4 pb-4">
                <SidebarSeparator className="mx-0" />
                <NavMain items={navSecondary} className="p-0" />
                <NavUser role={currentOrganization?.role} />
            </SidebarFooter>
            <SidebarRail />
        </Sidebar>
    );
}

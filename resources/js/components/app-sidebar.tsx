'use client';

import { usePage } from '@inertiajs/react';
import {
    BellRing,
    ChartColumn,
    ClipboardList,
    Clock,
    Folder,
    LayoutGrid,
    Lock,
    Moon,
    MonitorPlay,
    Settings,
    Sun,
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
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarRail,
    SidebarTrigger,
} from '@/components/ui/sidebar';
import { useAppearance } from '@/hooks/use-appearance';
import { index as alertsIndex } from '@/routes/alerts';
import dashboard from '@/routes/dashboard';
import { index as integrationsIndex } from '@/routes/integrations';
import { index as membersIndex } from '@/routes/members';
import {
    dangerZone,
    edit as organizationSettings,
} from '@/routes/organization';
import { index as projectsIndex } from '@/routes/projects';
import { index as reportsIndex } from '@/routes/reports';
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
            manageAlerts: boolean;
            manageOrganization: boolean;
            deleteOrganization: boolean;
            manageIntegrations: boolean;
            viewReports: boolean;
        };
    };
};

export function AppSidebar({ ...props }: React.ComponentProps<typeof Sidebar>) {
    const { organizations, currentOrganizationId, can } =
        usePage<PageProps>().props;
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const isDark = resolvedAppearance === 'dark';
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
                  icon: LayoutGrid,
              },
              {
                  title: 'Screencasts',
                  url: screencastsIndex({
                      organization: currentOrganization.slug,
                  }).url,
                  icon: MonitorPlay,
              },
              {
                  title: 'Edit time',
                  url: editTime({
                      organization: currentOrganization.slug,
                  }).url,
                  icon: Clock,
              },
              ...(can.organization.viewReports
                  ? [
                        {
                            title: 'Reports',
                            url: reportsIndex({
                                organization: currentOrganization.slug,
                            }).url,
                            icon: ChartColumn,
                        },
                    ]
                  : []),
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
                            icon: Folder,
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
              ...(can.organization.manageAlerts
                  ? [
                        {
                            title: 'Alerts',
                            url: alertsIndex({
                                organization: currentOrganization.slug,
                            }).url,
                            icon: BellRing,
                        },
                    ]
                  : []),
              ...(can.organization.manageOrganization ||
              can.organization.deleteOrganization ||
              can.organization.manageIntegrations
                  ? [
                        {
                            title: 'Settings',
                            url: settingsHome({
                                organization: currentOrganization.slug,
                            }).url,
                            activeUrl: `/${currentOrganization.slug}/settings`,
                            icon: Settings,
                        },
                    ]
                  : []),
          ]
        : [];

    return (
        <Sidebar
            variant="floating"
            collapsible="icon"
            className="font-sans"
            {...props}
        >
            <span
                aria-hidden="true"
                className="pointer-events-none absolute top-[38%] -right-[40%] -left-[40%] h-[260px] -rotate-12 rounded-[50%] border-t border-[rgb(212_196_234/0.06)] bg-[linear-gradient(180deg,rgb(95_32_135/0.11),transparent_60%)]"
            />
            <SidebarHeader className="relative gap-6 px-3 pt-5 pb-0">
                <div className="group/logo relative flex h-10 items-center justify-between px-1 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0">
                    <AppLogo className="px-0.5 transition-opacity group-data-[collapsible=icon]:px-0 group-data-[collapsible=icon]:group-hover/logo:opacity-0" />
                    <SidebarTrigger className="size-[30px] rounded-2xl text-sidebar-muted group-data-[collapsible=icon]:absolute group-data-[collapsible=icon]:inset-0 group-data-[collapsible=icon]:m-auto group-data-[collapsible=icon]:size-10 group-data-[collapsible=icon]:opacity-0 group-data-[collapsible=icon]:transition-opacity group-data-[collapsible=icon]:group-hover/logo:opacity-100 hover:bg-sidebar-accent! hover:text-sidebar-accent-foreground! focus-visible:ring-2 focus-visible:ring-sidebar-ring dark:text-sidebar-muted dark:hover:bg-sidebar-accent! dark:hover:text-sidebar-accent-foreground! [&_svg]:size-[18px]" />
                </div>
                <OrganizationSwitcher
                    organizations={organizations}
                    currentOrganizationId={currentOrganizationId}
                />
            </SidebarHeader>
            <SidebarContent className="relative mt-6">
                <NavMain items={navMain} />
            </SidebarContent>
            <SidebarFooter className="relative mx-3 mb-3 gap-3 border-t border-sidebar-rule px-0 pt-3 pb-0">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            variant="nav"
                            className="h-10 text-sidebar-muted"
                            tooltip={isDark ? 'Light mode' : 'Dark mode'}
                            aria-pressed={isDark}
                            onClick={() =>
                                updateAppearance(isDark ? 'light' : 'dark')
                            }
                        >
                            {isDark ? <Sun /> : <Moon />}
                            <span>{isDark ? 'Light mode' : 'Dark mode'}</span>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                <NavUser role={currentOrganization?.role} />
            </SidebarFooter>
            <SidebarRail />
        </Sidebar>
    );
}

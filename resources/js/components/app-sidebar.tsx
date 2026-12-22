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
    MonitorPlay,
    Plane,
    Settings,
    ShieldAlert,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import * as React from 'react';

import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { OrganizationSwitcher } from '@/components/organization-switcher';
import { ThemeSwitch } from '@/components/theme-switch';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarRail,
    SidebarTrigger,
} from '@/components/ui/sidebar';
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
import { index as securityIndex } from '@/routes/security';
import { index as taskTemplatesIndex } from '@/routes/task-templates';
import { edit as editTime } from '@/routes/time';
import { index as timeOffIndex } from '@/routes/timeOff';
import { index as timeOffApprovalsIndex } from '@/routes/timeOff/approvals';
import type { Organization } from '@/types';

// Brand credit: same in every language, so it is not translated.
const PRODUCT_CREDIT = 'Chronos by DevSquad';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
    securityOpenEvents: number | null;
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
            viewCompanyInsights: boolean;
            viewTeamDashboard: boolean;
            viewUserDashboard: boolean;
            viewSecurityEvents: boolean;
            requestTimeOff: boolean;
            approveTimeOff: boolean;
        };
    };
};

type Permissions = PageProps['can']['organization'];

type OrganizationRoute = (args: { organization: string }) => { url: string };

type NavItem = {
    titleKey: string;
    url: string;
    activeUrl?: string;
    icon: LucideIcon;
    badge?: number;
    textKey?: string;
};

function settingsRoute(permissions: Permissions): OrganizationRoute {
    if (permissions.manageOrganization) {
        return organizationSettings;
    }

    return permissions.deleteOrganization ? dangerZone : integrationsIndex;
}

function dashboardRoute(permissions: Permissions): OrganizationRoute {
    if (permissions.viewCompanyInsights) {
        return dashboard.company;
    }

    return permissions.viewTeamDashboard ? dashboard.team : dashboard.index;
}

function buildNavItems(
    slug: string,
    permissions: Permissions,
    securityOpenEvents: number | null,
): NavItem[] {
    const item = (
        titleKey: string,
        route: OrganizationRoute,
        icon: LucideIcon,
    ): NavItem => ({
        titleKey,
        url: route({ organization: slug }).url,
        icon,
    });

    const gatedItems: readonly (readonly [boolean, NavItem])[] = [
        [
            permissions.requestTimeOff || permissions.approveTimeOff,
            {
                ...item(
                    'Time off',
                    permissions.requestTimeOff
                        ? timeOffIndex
                        : timeOffApprovalsIndex,
                    Plane,
                ),
                activeUrl: timeOffIndex({ organization: slug }).url,
            },
        ],
        [permissions.viewReports, item('Reports', reportsIndex, ChartColumn)],
        [
            permissions.viewSecurityEvents,
            {
                ...item('Security', securityIndex, ShieldAlert),
                badge: securityOpenEvents ?? 0,
                textKey: 'open security events',
            },
        ],
        [permissions.manageRoles, item('Roles', rolesIndex, Lock)],
        [permissions.manageMembers, item('Members', membersIndex, Users)],
        [permissions.manageProjects, item('Projects', projectsIndex, Folder)],
        [
            permissions.manageProjects,
            item('Task Templates', taskTemplatesIndex, ClipboardList),
        ],
        [permissions.manageAlerts, item('Alerts', alertsIndex, BellRing)],
    ];

    return [
        {
            ...item('Dashboard', dashboardRoute(permissions), LayoutGrid),
            activeUrl: dashboard.index({ organization: slug }).url,
        },
        item('Screencasts', screencastsIndex, MonitorPlay),
        item('Edit time', editTime, Clock),
        ...gatedItems
            .filter(([isAllowed]) => isAllowed)
            .map(([, navItem]) => navItem),
        {
            ...item('Settings', settingsRoute(permissions), Settings),
            activeUrl: `/${slug}/settings`,
        },
    ];
}

export function AppSidebar({ ...props }: React.ComponentProps<typeof Sidebar>) {
    const { organizations, currentOrganizationId, securityOpenEvents, can } =
        usePage<PageProps>().props;
    const shortVersion = __APP_VERSION__.split('.').slice(0, 2).join('.');
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    const navMain = currentOrganization
        ? buildNavItems(
              currentOrganization.slug,
              can.organization,
              securityOpenEvents,
          )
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
                <ThemeSwitch />
                <NavUser role={currentOrganization?.role} />
                <div className="flex h-6 items-center justify-between px-1 text-[11px] text-sidebar-faint group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0">
                    <span className="truncate font-medium group-data-[collapsible=icon]:hidden">
                        {PRODUCT_CREDIT}
                    </span>
                    <span className="font-mono group-data-[collapsible=icon]:hidden">
                        v{__APP_VERSION__}
                    </span>
                    <span className="hidden font-mono group-data-[collapsible=icon]:inline">
                        v{shortVersion}
                    </span>
                </div>
            </SidebarFooter>
            <SidebarRail />
        </Sidebar>
    );
}

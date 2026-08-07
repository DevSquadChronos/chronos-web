import { Link, usePage } from '@inertiajs/react';
import {
    BarChart2,
    Columns,
    FileDown,
    FileText,
    // eslint-disable-next-line no-shadow-restricted-names
    Infinity,
    LayoutGrid,
    ShieldCheck,
    Table,
    Users,
    Zap,
} from 'lucide-react';

import { index as adminUsersIndex } from '@/actions/App/Http/Controllers/Admin/UsersController';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import {
    dashboard,
    flash,
    tabs,
    chart,
    board,
    csv,
    infiniteScroll,
    pdf,
} from '@/routes';
import { dashboard as adminDashboard } from '@/routes/admin';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { can } = usePage().props as unknown as {
        can: { accessAdmin: boolean };
    };

    const mainNavItems: NavItem[] = [
        { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
    ];

    const adminNavItems: NavItem[] = can.accessAdmin
        ? [
              {
                  title: 'Admin Dashboard',
                  href: adminDashboard(),
                  icon: ShieldCheck,
              },
              { title: 'Users', href: adminUsersIndex().url, icon: Users },
          ]
        : [];

    const featureNavItems: NavItem[] = [
        { title: 'Flash', href: flash(), icon: Zap },
        { title: 'Tabs', href: tabs(), icon: Table },
        { title: 'Chart', href: chart(), icon: BarChart2 },
        { title: 'Board', href: board(), icon: Columns },
        { title: 'Infinite Scroll', href: infiniteScroll(), icon: Infinity },
        { title: 'CSV', href: csv(), icon: FileText },
        { title: 'PDF', href: pdf(), icon: FileDown },
    ];

    return (
        <Sidebar>
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
                {can.accessAdmin && (
                    <NavMain items={adminNavItems} label="ADMIN" />
                )}
                <NavMain items={featureNavItems} label="EXAMPLES" />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}

import { usePage } from '@inertiajs/react';
import { useState } from 'react';

import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { StopImpersonation } from '@/components/stop-impersonation';
import { SidebarProvider } from '@/components/ui/sidebar';
import { cn } from '@/lib/utils';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const sidebarOpen = usePage().props.sidebarOpen ?? true;
    const [open, setOpen] = useState(sidebarOpen);

    return (
        <SidebarProvider defaultOpen={open}>
            <div
                className={cn(
                    'drawer min-h-screen lg:drawer-open',
                    open && 'drawer-open',
                )}
            >
                <input
                    id="sidebar-drawer"
                    type="checkbox"
                    className="drawer-toggle"
                    checked={open}
                    onChange={(e) => setOpen(e.target.checked)}
                />

                <div className="drawer-content flex min-h-screen flex-col bg-base-200">
                    <StopImpersonation />
                    <AppSidebarHeader
                        breadcrumbs={breadcrumbs}
                        onToggle={() => setOpen((p) => !p)}
                    />
                    <main className="flex-1 py-10">
                        <div className="px-4 sm:px-6 lg:px-8">{children}</div>
                    </main>
                </div>

                <div className="drawer-side z-50">
                    <label
                        htmlFor="sidebar-drawer"
                        aria-label="close sidebar"
                        className="drawer-overlay"
                    />
                    <AppSidebar />
                </div>
            </div>
        </SidebarProvider>
    );
}

import type { PropsWithChildren } from 'react';
import { AppHeader } from '@/components/app-header';
import { AppSidebar } from '@/components/app-sidebar';
import { StopImpersonation } from '@/components/stop-impersonation';
import { SidebarInset, SidebarProvider } from '@/components/ui/sidebar';

export default function AppSidebarLayout({
    children,
}: Readonly<PropsWithChildren>) {
    return (
        <SidebarProvider>
            <AppSidebar />
            <SidebarInset>
                <StopImpersonation />
                <AppHeader />
                <div className="flex flex-1 flex-col gap-4 p-4">{children}</div>
            </SidebarInset>
        </SidebarProvider>
    );
}

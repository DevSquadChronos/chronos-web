import type { PropsWithChildren } from 'react';
import { AppSidebar } from '@/components/app-sidebar';
import { Navbar } from '@/components/navbar';
import { SidebarInset, SidebarProvider } from '@/components/ui/sidebar';

export default function AppSidebarLayout({
    children,
}: Readonly<PropsWithChildren>) {
    return (
        <SidebarProvider>
            <AppSidebar />
            <SidebarInset>
                <Navbar />
                <div className="min-h-0 flex-1 overflow-y-auto">
                    <div className="@container mx-auto flex w-full max-w-7xl flex-col gap-4 p-4">
                        {children}
                    </div>
                </div>
            </SidebarInset>
        </SidebarProvider>
    );
}

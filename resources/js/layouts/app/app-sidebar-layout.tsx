import type { PropsWithChildren } from 'react';
import { AppSidebar } from '@/components/app-sidebar';
import { Navbar } from '@/components/navbar';
import { SidebarInset, SidebarProvider } from '@/components/ui/sidebar';
import { cn } from '@/lib/utils';

type Props = PropsWithChildren<{
    fullWidth?: boolean;
    scene?: boolean;
}>;

export default function AppSidebarLayout({
    children,
    fullWidth = false,
    scene = false,
}: Readonly<Props>) {
    return (
        <SidebarProvider className={cn(scene && 'bg-background')}>
            <AppSidebar />
            <SidebarInset className={cn(scene && 'bg-transparent')}>
                <Navbar />
                <div className="min-h-0 flex-1 overflow-y-auto">
                    <div
                        className={cn(
                            '@container flex w-full flex-col',
                            !fullWidth && 'mx-auto max-w-7xl gap-4 p-4',
                        )}
                    >
                        {children}
                    </div>
                </div>
            </SidebarInset>
        </SidebarProvider>
    );
}

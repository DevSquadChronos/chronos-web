import { usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { AppSidebar } from '@/components/app-sidebar';
import { Navbar } from '@/components/navbar';
import { SidebarInset, SidebarProvider } from '@/components/ui/sidebar';
import { cn } from '@/lib/utils';

type Props = PropsWithChildren<{
    scene?: boolean;
}>;

export default function AppSidebarLayout({
    children,
    scene = false,
}: Readonly<Props>) {
    const { sidebarOpen } = usePage().props;

    return (
        <SidebarProvider
            defaultOpen={sidebarOpen}
            className={cn(scene && 'bg-background')}
        >
            <AppSidebar />
            <SidebarInset className={cn(scene && 'bg-transparent')}>
                <Navbar />
                <div className="min-h-0 flex-1 overflow-y-auto">
                    <div className="@container mx-auto flex w-full max-w-[100rem] flex-col gap-4 p-4">
                        {children}
                    </div>
                </div>
            </SidebarInset>
        </SidebarProvider>
    );
}

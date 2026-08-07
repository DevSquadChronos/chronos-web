import { Menu } from 'lucide-react';

import { Breadcrumbs } from '@/components/breadcrumbs';
import { NotificationsBell } from '@/components/notifications-bell';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
    onToggle,
}: {
    readonly breadcrumbs?: BreadcrumbItemType[];
    readonly onToggle?: () => void;
}) {
    return (
        <header className="sticky top-0 z-40 flex h-16 shrink-0 items-center gap-x-4 border-b border-base-300 bg-base-100 px-4 shadow-sm sm:gap-x-6 sm:px-6 lg:px-8">
            <button
                type="button"
                onClick={onToggle}
                className="btn btn-square btn-ghost btn-sm lg:hidden"
                aria-label="Toggle sidebar"
            >
                <Menu className="h-5 w-5" />
            </button>

            <div className="h-6 w-px bg-base-300 lg:hidden" />

            <div className="flex flex-1 items-center gap-2">
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>

            <div className="flex items-center gap-2">
                <NotificationsBell />
            </div>
        </header>
    );
}

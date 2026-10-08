import { CloudDownload } from 'lucide-react';
import type { ReactNode } from 'react';
import DashboardSwitcher from '@/components/dashboard/dashboard-switcher';
import type { DashboardKind } from '@/components/dashboard/dashboard-switcher';
import PeriodTabs from '@/components/dashboard/period-tabs';
import TimezoneSelect from '@/components/time/timezone-select';
import { buttonVariants } from '@/components/ui/button';
import { dashboardPeriodQuery } from '@/lib/dashboard';
import { cn } from '@/lib/utils';
import type { DashboardPeriod, DashboardWindow } from '@/types/dashboard';

type Props = {
    readonly current: DashboardKind;
    readonly canViewTeam: boolean;
    readonly organization: string;
    readonly href: string;
    readonly exportHref: string;
    readonly query?: Readonly<Record<string, string | string[]>>;
    readonly period: DashboardPeriod;
    readonly window: Readonly<DashboardWindow>;
    readonly timezone: string;
    readonly children: ReactNode;
};

export default function DashboardHeader({
    current,
    canViewTeam,
    organization,
    href,
    exportHref,
    query,
    period,
    window,
    timezone,
    children,
}: Props) {
    return (
        <header className="flex min-h-18 flex-wrap items-center justify-between gap-x-4 gap-y-3 border-b border-slate-200 bg-card px-6 py-3 @min-[1450px]:flex-nowrap dark:border-slate-700">
            <div className="flex min-w-0 flex-wrap items-center gap-2.5 @min-[1450px]:shrink-0">
                <DashboardSwitcher
                    current={current}
                    canViewTeam={canViewTeam}
                    organization={organization}
                    query={dashboardPeriodQuery(period, window)}
                />

                {children}
            </div>

            <div className="flex min-w-0 flex-wrap items-center gap-2 @min-[1450px]:flex-nowrap">
                <a
                    href={exportHref}
                    download
                    className={cn(
                        buttonVariants({
                            variant: 'outline-neutral',
                            size: 'sm',
                        }),
                        'h-9 shrink-0',
                    )}
                >
                    <CloudDownload />
                    Export
                </a>
                <TimezoneSelect
                    organization={organization}
                    timezone={timezone}
                    className="h-9 max-w-80 min-w-36 rounded-[8px]"
                />
                <PeriodTabs
                    href={href}
                    query={query}
                    period={period}
                    window={window}
                    timezone={timezone}
                />
            </div>
        </header>
    );
}

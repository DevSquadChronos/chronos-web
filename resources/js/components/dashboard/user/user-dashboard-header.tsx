import { CloudDownload } from 'lucide-react';
import DashboardSwitcher from '@/components/dashboard/dashboard-switcher';
import PeriodTabs from '@/components/dashboard/user/period-tabs';
import TimezoneSelect from '@/components/time/timezone-select';
import { buttonVariants } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { exportMethod as dashboardExport } from '@/routes/dashboard';
import type {
    UserDashboardPeriod,
    UserDashboardViewer,
    UserDashboardWindow,
} from '@/types/user-dashboard';

type Props = {
    readonly organization: string;
    readonly canViewTeamDashboard: boolean;
    readonly viewer: Readonly<UserDashboardViewer>;
    readonly period: UserDashboardPeriod;
    readonly window: Readonly<UserDashboardWindow>;
    readonly timezone: string;
};

export default function UserDashboardHeader({
    organization,
    canViewTeamDashboard,
    viewer,
    period,
    window,
    timezone,
}: Props) {
    return (
        <header className="flex min-h-18 flex-wrap items-center justify-between gap-4 border-b border-slate-200 bg-card px-6 py-3 dark:border-slate-700">
            <div className="flex items-center gap-4">
                <DashboardSwitcher
                    current="user"
                    canViewTeam={canViewTeamDashboard}
                    organization={organization}
                    className="text-lg font-semibold"
                />

                <Select value={String(viewer.id)}>
                    <SelectTrigger size="sm" aria-label="User" className="w-50">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={String(viewer.id)}>
                            {viewer.name}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>

            <div className="flex flex-wrap items-center gap-3">
                <a
                    href={dashboardExport.url(
                        { organization },
                        {
                            query:
                                period === 'range'
                                    ? {
                                          period,
                                          start: window.startDate,
                                          end: window.endDate,
                                      }
                                    : { period },
                        },
                    )}
                    download
                    className={buttonVariants({
                        variant: 'outline-neutral',
                        size: 'sm',
                    })}
                >
                    <CloudDownload />
                    Export
                </a>
                <TimezoneSelect
                    organization={organization}
                    timezone={timezone}
                    className="h-10 rounded-[8px]"
                />
                <PeriodTabs
                    organization={organization}
                    period={period}
                    window={window}
                    timezone={timezone}
                />
            </div>
        </header>
    );
}

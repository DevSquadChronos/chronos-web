import { CloudDownload } from 'lucide-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import DashboardSwitcher from '@/components/dashboard/dashboard-switcher';
import type { DashboardKind } from '@/components/dashboard/dashboard-switcher';
import PeriodTabs from '@/components/dashboard/period-tabs';
import PageHeader from '@/components/page-header';
import TimezoneSelect from '@/components/time/timezone-select';
import type { PeriodOption } from '@/lib/dashboard';
import { dashboardPeriodQuery } from '@/lib/dashboard';
import type { DashboardPeriod, DashboardWindow } from '@/types/dashboard';

type Props = {
    readonly current: DashboardKind;
    readonly periodOptions?: readonly PeriodOption[];
    readonly organization: string;
    readonly title: string;
    readonly context: string;
    readonly href: string;
    readonly exportHref?: string;
    readonly query?: Readonly<Record<string, string | string[]>>;
    readonly period: DashboardPeriod;
    readonly window: Readonly<DashboardWindow>;
    readonly timezone: string;
    readonly children?: ReactNode;
};

export default function DashboardHeader({
    current,
    periodOptions,
    organization,
    title,
    context,
    href,
    exportHref,
    query,
    period,
    window,
    timezone,
    children,
}: Props) {
    const { t } = useTranslation();

    return (
        <div className="flex flex-col gap-5 font-sans">
            <PageHeader
                title={title}
                description={context}
                badges={
                    <DashboardSwitcher
                        current={current}
                        organization={organization}
                        query={dashboardPeriodQuery(period, window)}
                    />
                }
                actions={
                    exportHref === undefined ? null : (
                        <a
                            href={exportHref}
                            download
                            className="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-full border border-input px-3 text-[13px]/[18px] font-semibold text-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            <CloudDownload
                                className="size-4"
                                aria-hidden="true"
                            />
                            {t('dashboard.header.export')}
                        </a>
                    )
                }
            />

            <div
                role="toolbar"
                aria-label={t('dashboard.header.filters')}
                className="flex flex-wrap items-start gap-3"
            >
                <div className="flex min-w-0 flex-wrap items-center gap-3">
                    {children}
                </div>

                <div className="ms-auto flex min-w-0 flex-wrap items-center gap-3">
                    <TimezoneSelect
                        organization={organization}
                        timezone={timezone}
                        className="h-10 w-[220px] max-w-full gap-3 rounded-full border-input bg-card pr-3 pl-4 font-medium text-foreground [&>span>svg]:hidden"
                    />
                    <PeriodTabs
                        options={periodOptions}
                        href={href}
                        query={query}
                        period={period}
                        window={window}
                        timezone={timezone}
                    />
                </div>
            </div>
        </div>
    );
}

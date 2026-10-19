import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import type { ReactNode } from 'react';
import RecentScreencastsSection from '@/components/dashboard/user/recent-screencasts-section';
import SummarySection from '@/components/dashboard/user/summary-section';
import TimelineSection, {
    TimelineReadout,
} from '@/components/dashboard/user/timeline-section';
import TopProjectsSection from '@/components/dashboard/user/top-projects-section';
import TopTasksSection from '@/components/dashboard/user/top-tasks-section';
import UsageListSection from '@/components/dashboard/user/usage-list-section';
import UserDashboardHeader from '@/components/dashboard/user/user-dashboard-header';
import DashboardWidget from '@/components/dashboard-widget';
import GetStartedCard from '@/components/get-started-card';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { resolveBrowserTimezone } from '@/lib/timezones';
import {
    SECTION_CARD_CLASSES,
    UNAVAILABLE_METRICS,
} from '@/lib/user-dashboard';
import type { USER_DASHBOARD_SLOTS } from '@/lib/user-dashboard';
import { index as screencastsIndex } from '@/routes/screencasts';
import dayRoute from '@/routes/time/day';
import timezoneRoute from '@/routes/time/timezone';
import type { Organization } from '@/types';
import type { UserDashboardPageProps } from '@/types/user-dashboard';

type PageProps = UserDashboardPageProps & {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

const SECTION_LINK_CLASSES =
    'text-sm font-semibold text-indigo-600 hover:underline dark:text-indigo-400';

type SectionCardProps = {
    readonly title?: string;
    readonly action?: ReactNode;
    readonly footer?: ReactNode;
    readonly slot: (typeof USER_DASHBOARD_SLOTS)[number];
    readonly children: ReactNode;
};

function SectionCard({
    title,
    action,
    footer,
    slot,
    children,
}: SectionCardProps) {
    return (
        <Card className={SECTION_CARD_CLASSES}>
            {title === undefined ? null : (
                <CardHeader className="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-2 px-0 pb-4">
                    <CardTitle className="text-base font-semibold">
                        {title}
                    </CardTitle>
                    {action}
                </CardHeader>
            )}

            <CardContent className="flex flex-1 flex-col px-0">
                <DashboardWidget
                    slot={slot}
                    fallback={
                        <div className="flex flex-col gap-3">
                            <Skeleton className="h-6 w-40" />
                            <Skeleton className="h-4 w-full" />
                            <Skeleton className="h-4 w-2/3" />
                        </div>
                    }
                >
                    {children}
                </DashboardWidget>
            </CardContent>

            {footer === undefined ? null : (
                <div className="flex justify-end pt-4">{footer}</div>
            )}
        </Card>
    );
}

export default function UserDashboard() {
    const {
        organizations,
        currentOrganizationId,
        viewer,
        period,
        window,
        timezone,
        hasStoredTimezone,
        canViewTeamDashboard,
    } = usePage<PageProps>().props;
    const organization =
        organizations.find(
            (candidate) => candidate.id === currentOrganizationId,
        )?.slug ?? '';

    const screencastsHref = screencastsIndex.url(
        { organization },
        {
            query: window.isSingleDay
                ? { view: 'day', date: window.startDate }
                : {
                      view: 'range',
                      range_start: window.startDate,
                      range_end: window.endDate,
                  },
        },
    );

    const browserTimezone = resolveBrowserTimezone();

    useEffect(() => {
        if (organization === '' || hasStoredTimezone) {
            return;
        }

        router.put(
            timezoneRoute.update.url({ organization }),
            { timezone: browserTimezone },
            { preserveScroll: true },
        );
    }, [browserTimezone, hasStoredTimezone, organization]);

    return (
        <>
            <Head title="Dashboard" />

            <UserDashboardHeader
                organization={organization}
                canViewTeamDashboard={canViewTeamDashboard}
                viewer={viewer}
                period={period}
                window={window}
                timezone={timezone}
            />

            <div className="flex flex-col gap-6 p-6">
                <GetStartedCard />

                <SectionCard slot="summary">
                    <SummarySection />
                </SectionCard>

                <SectionCard
                    title="Timeline"
                    slot="timeline"
                    action={<TimelineReadout timezone={timezone} />}
                    footer={
                        <Link
                            method="put"
                            as="button"
                            href={dayRoute.update.url({ organization })}
                            data={{ date: window.endDate }}
                            className={SECTION_LINK_CLASSES}
                        >
                            Timeline report
                        </Link>
                    }
                >
                    <TimelineSection timezone={timezone} />
                </SectionCard>

                <SectionCard
                    title="Recent screencasts"
                    slot="recentScreencasts"
                    action={
                        <Link
                            href={screencastsHref}
                            className={SECTION_LINK_CLASSES}
                        >
                            All screencasts
                        </Link>
                    }
                >
                    <RecentScreencastsSection
                        href={screencastsHref}
                        viewerName={viewer.name}
                        timezone={timezone}
                    />
                </SectionCard>

                <div className="grid grid-cols-[repeat(auto-fit,minmax(min(420px,100%),1fr))] gap-6">
                    <UsageListSection
                        title="Top used websites & applications"
                        items={UNAVAILABLE_METRICS.topUsage}
                        emptyTitle="No usage recorded"
                        emptyBody="Nothing tracked for websites or applications in this period"
                    />
                    <UsageListSection
                        title="Top used unproductive websites & applications"
                        items={UNAVAILABLE_METRICS.topUnproductiveUsage}
                        tone="danger"
                        emptyTitle="No unproductive usage"
                        emptyBody="Nothing flagged as unproductive in this period"
                    />
                    <SectionCard title="Top projects" slot="topProjects">
                        <TopProjectsSection />
                    </SectionCard>
                    <SectionCard title="Top tasks" slot="topTasks">
                        <TopTasksSection />
                    </SectionCard>
                </div>
            </div>
        </>
    );
}

UserDashboard.layout = { fullWidth: true };

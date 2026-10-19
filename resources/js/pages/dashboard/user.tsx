import { Head, Link, usePage } from '@inertiajs/react';
import DashboardHeader from '@/components/dashboard/dashboard-header';
import SectionCard from '@/components/dashboard/section-card';
import TopProjectsSection from '@/components/dashboard/top-projects-section';
import TopTasksSection from '@/components/dashboard/top-tasks-section';
import UsageListSection from '@/components/dashboard/usage-list-section';
import RecentScreencastsSection from '@/components/dashboard/user/recent-screencasts-section';
import SummarySection from '@/components/dashboard/user/summary-section';
import TimelineSection, {
    TimelineReadout,
} from '@/components/dashboard/user/timeline-section';
import ViewerSelect from '@/components/dashboard/user/viewer-select';
import GetStartedCard from '@/components/get-started-card';
import { useAutoSaveTimezone } from '@/hooks/use-auto-save-timezone';
import {
    UNAVAILABLE_METRICS,
    dashboardPeriodQuery,
    screencastsPeriodQuery,
} from '@/lib/dashboard';
import {
    exportMethod as dashboardExport,
    index as dashboardIndex,
} from '@/routes/dashboard';
import { index as screencastsIndex } from '@/routes/screencasts';
import dayRoute from '@/routes/time/day';
import type { Organization } from '@/types';
import type { UserDashboardPageProps } from '@/types/user-dashboard';

type PageProps = UserDashboardPageProps & {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

const SECTION_LINK_CLASSES =
    'text-sm font-semibold text-indigo-600 hover:underline dark:text-indigo-400';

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
        { query: screencastsPeriodQuery(window) },
    );

    useAutoSaveTimezone(organization, hasStoredTimezone);

    return (
        <>
            <Head title="Dashboard" />

            <DashboardHeader
                current="user"
                canViewTeam={canViewTeamDashboard}
                organization={organization}
                href={dashboardIndex.url({ organization })}
                exportHref={dashboardExport.url(
                    { organization },
                    { query: dashboardPeriodQuery(period, window) },
                )}
                period={period}
                window={window}
                timezone={timezone}
            >
                <ViewerSelect viewer={viewer} />
            </DashboardHeader>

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

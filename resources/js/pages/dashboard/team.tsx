import { Head, Link, usePage } from '@inertiajs/react';
import DashboardHeader from '@/components/dashboard/dashboard-header';
import SectionCard from '@/components/dashboard/section-card';
import ComparePeopleSection from '@/components/dashboard/team/compare-people-section';
import TeamFilters from '@/components/dashboard/team/team-filters';
import TeamScreencastsSection from '@/components/dashboard/team/team-screencasts-section';
import TeamSummarySection from '@/components/dashboard/team/team-summary-section';
import UnusualActivitySection from '@/components/dashboard/team/unusual-activity-section';
import TopProjectsSection from '@/components/dashboard/top-projects-section';
import TopTasksSection from '@/components/dashboard/top-tasks-section';
import UsageListSection from '@/components/dashboard/usage-list-section';
import { useAutoSaveTimezone } from '@/hooks/use-auto-save-timezone';
import { useTeamDashboardQuery } from '@/hooks/use-team-dashboard-query';
import { UNAVAILABLE_METRICS, screencastsPeriodQuery } from '@/lib/dashboard';
import { team as teamDashboard } from '@/routes/dashboard';
import { exportMethod as teamExport } from '@/routes/dashboard/team';
import { index as screencastsIndex } from '@/routes/screencasts';
import type { Organization } from '@/types';
import type { TeamDashboardPageProps } from '@/types/dashboard';

type PageProps = TeamDashboardPageProps & {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

const SECTION_LINK_CLASSES =
    'text-sm font-semibold text-indigo-600 hover:underline dark:text-indigo-400';

export default function TeamDashboard() {
    const {
        organizations,
        currentOrganizationId,
        period,
        window,
        timezone,
        hasStoredTimezone,
        filters,
        projectOptions,
        roleOptions,
        personOptions,
        canFilterByRole,
        canViewTeamScreencasts,
    } = usePage<PageProps>().props;
    const organization =
        organizations.find(
            (candidate) => candidate.id === currentOrganizationId,
        )?.slug ?? '';

    useAutoSaveTimezone(organization, hasStoredTimezone);

    const { query, filterQuery, setPeople, setProjects, setRoles, clear } =
        useTeamDashboardQuery(organization, { period, window, filters });

    const screencastsHref = (member?: number) =>
        screencastsIndex.url(
            { organization },
            {
                query: {
                    ...(member === undefined ? {} : { member }),
                    ...screencastsPeriodQuery(window),
                },
            },
        );

    return (
        <>
            <Head title="Dashboard" />

            <DashboardHeader
                current="team"
                canViewTeam
                organization={organization}
                href={teamDashboard.url({ organization })}
                exportHref={teamExport.url({ organization }, { query })}
                query={filterQuery}
                period={period}
                window={window}
                timezone={timezone}
            >
                <TeamFilters
                    filters={filters}
                    personOptions={personOptions}
                    projectOptions={projectOptions}
                    roleOptions={roleOptions}
                    canFilterByRole={canFilterByRole}
                    onPeopleChange={setPeople}
                    onProjectsChange={setProjects}
                    onRolesChange={setRoles}
                    onClear={clear}
                />
            </DashboardHeader>

            <div className="flex flex-col gap-6 p-6">
                <SectionCard slot="summary">
                    <TeamSummarySection />
                </SectionCard>

                <SectionCard slot="comparePeople">
                    <ComparePeopleSection />
                </SectionCard>

                {canViewTeamScreencasts ? (
                    <SectionCard
                        title="Recent screencasts"
                        slot="recentScreencasts"
                        action={
                            <Link
                                href={screencastsHref()}
                                className={SECTION_LINK_CLASSES}
                            >
                                All screencasts
                            </Link>
                        }
                    >
                        <TeamScreencastsSection
                            hrefFor={screencastsHref}
                            timezone={timezone}
                        />
                    </SectionCard>
                ) : null}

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
                    <UsageListSection
                        title="Top used unrated websites & applications"
                        items={UNAVAILABLE_METRICS.topUnratedUsage}
                        tone="neutral"
                        emptyTitle="No unrated usage"
                        emptyBody="Nothing waiting for a rating in this period"
                    />
                    <SectionCard
                        title="Unusual activity"
                        slot="unusualActivity"
                    >
                        <UnusualActivitySection period={period} />
                    </SectionCard>
                    <SectionCard title="Top projects" slot="topProjects">
                        <TopProjectsSection centerLabel="Team" />
                    </SectionCard>
                    <SectionCard title="Top tasks" slot="topTasks">
                        <TopTasksSection />
                    </SectionCard>
                </div>
            </div>
        </>
    );
}

TeamDashboard.layout = { fullWidth: true };

import { Head, usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import DashboardHeader from '@/components/dashboard/dashboard-header';
import SectionCard, {
    SectionLink,
    TileGridSkeleton,
} from '@/components/dashboard/section-card';
import { TEAM_NOTHING_TO_SHOW_BODY } from '@/components/dashboard/section-empty-state';
import SummaryMetrics from '@/components/dashboard/summary-metrics';
import ComparePeopleSection, {
    ComparePeopleSkeleton,
} from '@/components/dashboard/team/compare-people-section';
import TeamFilters from '@/components/dashboard/team/team-filters';
import TeamScreencastsSection from '@/components/dashboard/team/team-screencasts-section';
import TeamSummarySection from '@/components/dashboard/team/team-summary-section';
import UnusualActivitySection from '@/components/dashboard/team/unusual-activity-section';
import TopProjectsSection from '@/components/dashboard/top-projects-section';
import TopTasksSection from '@/components/dashboard/top-tasks-section';
import UsageListSection from '@/components/dashboard/usage-list-section';
import DashboardWidget from '@/components/dashboard-widget';
import { Button } from '@/components/ui/button';
import { useTeamDashboardQuery } from '@/hooks/use-team-dashboard-query';
import {
    UNAVAILABLE_METRICS,
    formatPeriodLabel,
    screencastsPeriodQuery,
} from '@/lib/dashboard';
import { team as teamDashboard } from '@/routes/dashboard';
import { exportMethod as teamExport } from '@/routes/dashboard/team';
import { index as projectsIndex } from '@/routes/projects';
import { index as screencastsIndex } from '@/routes/screencasts';
import type { Organization } from '@/types';
import type { TeamDashboardPageProps } from '@/types/dashboard';

type PageProps = TeamDashboardPageProps & {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function TeamDashboard() {
    const {
        organizations,
        currentOrganizationId,
        period,
        window,
        timezone,
        filters,
        projectOptions,
        roleOptions,
        personOptions,
        canViewTeamScreencasts,
        can,
    } = usePage<PageProps>().props;
    const organization =
        organizations.find(
            (candidate) => candidate.id === currentOrganizationId,
        )?.slug ?? '';
    const periodLabel = formatPeriodLabel(period, window);
    const peoplePart =
        filters.people.length === 0
            ? 'All people'
            : `${filters.people.length} of ${personOptions.active.length} people`;

    const hasFilters =
        filters.people.length > 0 ||
        filters.projects.length > 0 ||
        filters.roles.length > 0;

    const { query, filterQuery, setPeople, setProjects, setRoles, clear } =
        useTeamDashboardQuery(organization, { period, window, filters });

    const screencastsHref = screencastsIndex.url(
        { organization },
        { query: screencastsPeriodQuery(window) },
    );

    return (
        <>
            <Head title="Dashboard" />

            <div className="flex flex-col gap-4">
                <DashboardHeader
                    current="team"
                    organization={organization}
                    title="Team dashboard"
                    context={`${peoplePart} · ${periodLabel}`}
                    href={teamDashboard.url({ organization })}
                    exportHref={teamExport.url({ organization }, { query })}
                    query={filterQuery}
                    period={period}
                    window={window}
                    timezone={timezone}
                    contextAction={
                        hasFilters ? (
                            <Button
                                variant="ghost"
                                size="xs"
                                className="-my-1"
                                onClick={clear}
                            >
                                Clear filters
                            </Button>
                        ) : null
                    }
                >
                    <TeamFilters
                        filters={filters}
                        personOptions={personOptions}
                        projectOptions={projectOptions}
                        roleOptions={roleOptions}
                        onPeopleChange={setPeople}
                        onProjectsChange={setProjects}
                        onRolesChange={setRoles}
                    />
                </DashboardHeader>

                <DashboardWidget
                    slot="summary"
                    fallback={
                        <SummaryMetrics
                            isLoading
                            trackedSeconds={0}
                            manualSeconds={0}
                            idleSeconds={0}
                            meetingSeconds={0}
                            trackedCaption=""
                        />
                    }
                >
                    <TeamSummarySection />
                </DashboardWidget>

                <DashboardWidget
                    slot="comparePeople"
                    fallback={<ComparePeopleSkeleton />}
                >
                    <ComparePeopleSection />
                </DashboardWidget>

                {canViewTeamScreencasts ? (
                    <SectionCard
                        title="Recent screencasts"
                        subtitle="Latest capture per person"
                        slot="recentScreencasts"
                        action={
                            <SectionLink href={screencastsHref}>
                                All screencasts
                            </SectionLink>
                        }
                        fallback={<TileGridSkeleton />}
                    >
                        <TeamScreencastsSection
                            organization={organization}
                            timezone={timezone}
                        />
                    </SectionCard>
                ) : null}

                <div className="grid grid-cols-[repeat(auto-fit,minmax(min(480px,100%),1fr))] gap-4">
                    <SectionCard
                        title="Top used websites & applications"
                        slot="summary"
                    >
                        <UsageListSection
                            items={UNAVAILABLE_METRICS.topUsage}
                            emptyTitle="No usage recorded"
                            emptyBody="Nothing tracked for websites or applications in this period"
                            quietBody={TEAM_NOTHING_TO_SHOW_BODY}
                        />
                    </SectionCard>
                    <SectionCard
                        title="Top used unproductive websites & applications"
                        slot="summary"
                    >
                        <UsageListSection
                            items={UNAVAILABLE_METRICS.topUnproductiveUsage}
                            tone="danger"
                            emptyIcon={ShieldCheck}
                            emptyFramed={false}
                            emptyTitle="No unproductive usage"
                            emptyBody="Nothing flagged as unproductive in this period."
                            quietBody={TEAM_NOTHING_TO_SHOW_BODY}
                        />
                    </SectionCard>
                    <SectionCard
                        title="Top used unrated websites & applications"
                        slot="summary"
                    >
                        <UsageListSection
                            items={UNAVAILABLE_METRICS.topUnratedUsage}
                            tone="neutral"
                            emptyTitle="No unrated usage"
                            emptyBody="Nothing waiting for a rating in this period"
                            quietBody={TEAM_NOTHING_TO_SHOW_BODY}
                        />
                    </SectionCard>
                    <SectionCard
                        title="Unusual activity"
                        slot="unusualActivity"
                    >
                        <UnusualActivitySection period={period} />
                    </SectionCard>
                    <TopProjectsSection
                        centerLabel="Team"
                        meta={periodLabel}
                        quietBody={TEAM_NOTHING_TO_SHOW_BODY}
                        reportHref={
                            can.organization.manageProjects
                                ? projectsIndex.url({ organization })
                                : undefined
                        }
                    />
                    <SectionCard title="Top tasks" slot="topTasks">
                        <TopTasksSection
                            quietBody={TEAM_NOTHING_TO_SHOW_BODY}
                        />
                    </SectionCard>
                </div>
            </div>
        </>
    );
}

TeamDashboard.layout = { scene: true };

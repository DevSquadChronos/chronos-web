import { Head, usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import DashboardHeader from '@/components/dashboard/dashboard-header';
import SectionCard, {
    SectionLink,
    TileGridSkeleton,
} from '@/components/dashboard/section-card';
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
import { useFormat } from '@/lib/format';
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
    const { t } = useTranslation();
    const { locale } = useFormat();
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
    const periodLabel = formatPeriodLabel(
        period,
        window,
        { today: t('Today'), yesterday: t('Yesterday') },
        locale,
    );
    const peoplePart =
        filters.people.length === 0
            ? t('All people')
            : t('{{selected}} of {{count}} people', {
                  selected: filters.people.length,
                  count: personOptions.active.length,
              });
    const quietBody = t(
        'This fills in once the selected people track time in the period.',
    );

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
            <Head title={t('Dashboard')} />

            <div className="flex flex-col gap-4">
                <DashboardHeader
                    current="team"
                    organization={organization}
                    title={t('Team dashboard')}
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
                                {t('Clear filters')}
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
                        title={t('Recent screencasts')}
                        subtitle={t('Latest capture per person')}
                        slot="recentScreencasts"
                        action={
                            <SectionLink href={screencastsHref}>
                                {t('All screencasts')}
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
                        title={t('Top used websites & applications')}
                        slot="summary"
                    >
                        <UsageListSection
                            items={UNAVAILABLE_METRICS.topUsage}
                            emptyTitle={t('No usage recorded')}
                            emptyBody={t(
                                'Nothing tracked for websites or applications in this period',
                            )}
                            quietBody={quietBody}
                        />
                    </SectionCard>
                    <SectionCard
                        title={t(
                            'Top used unproductive websites & applications',
                        )}
                        slot="summary"
                    >
                        <UsageListSection
                            items={UNAVAILABLE_METRICS.topUnproductiveUsage}
                            tone="danger"
                            emptyIcon={ShieldCheck}
                            emptyFramed={false}
                            emptyTitle={t('No unproductive usage')}
                            emptyBody={t(
                                'Nothing flagged as unproductive in this period.',
                            )}
                            quietBody={quietBody}
                        />
                    </SectionCard>
                    <SectionCard
                        title={t('Top used unrated websites & applications')}
                        slot="summary"
                    >
                        <UsageListSection
                            items={UNAVAILABLE_METRICS.topUnratedUsage}
                            tone="neutral"
                            emptyTitle={t('No unrated usage')}
                            emptyBody={t(
                                'Nothing waiting for a rating in this period',
                            )}
                            quietBody={quietBody}
                        />
                    </SectionCard>
                    <SectionCard
                        title={t('Unusual activity')}
                        slot="unusualActivity"
                    >
                        <UnusualActivitySection period={period} />
                    </SectionCard>
                    <TopProjectsSection
                        centerLabel={t('Team')}
                        meta={periodLabel}
                        quietBody={quietBody}
                        reportHref={
                            can.organization.manageProjects
                                ? projectsIndex.url({ organization })
                                : undefined
                        }
                    />
                    <SectionCard title={t('Top tasks')} slot="topTasks">
                        <TopTasksSection quietBody={quietBody} />
                    </SectionCard>
                </div>
            </div>
        </>
    );
}

TeamDashboard.layout = { scene: true };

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
import { useAutoSaveTimezone } from '@/hooks/use-auto-save-timezone';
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
        hasStoredTimezone,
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
        { today: t('common.today'), yesterday: t('common.yesterday') },
        locale,
    );
    const peoplePart =
        filters.people.length === 0
            ? t('dashboard.people.allPeopleLabel')
            : t('dashboard.team.peopleOf', {
                  selected: filters.people.length,
                  count: personOptions.active.length,
              });
    const quietBody = t('dashboard.empty.teamBody');

    useAutoSaveTimezone(organization, hasStoredTimezone);

    const { query, filterQuery, setPeople, setProjects, setRoles, clear } =
        useTeamDashboardQuery(organization, { period, window, filters });

    const screencastsHref = screencastsIndex.url(
        { organization },
        { query: screencastsPeriodQuery(window) },
    );

    return (
        <>
            <Head title={t('dashboard.page.dashboard')} />

            <div className="flex flex-col gap-4">
                <DashboardHeader
                    current="team"
                    organization={organization}
                    title={t('dashboard.page.team')}
                    context={`${peoplePart} · ${periodLabel}`}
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
                        onPeopleChange={setPeople}
                        onProjectsChange={setProjects}
                        onRolesChange={setRoles}
                        onClear={clear}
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
                        title={t('dashboard.screencasts.recent')}
                        subtitle={t('dashboard.team.latestCapture')}
                        slot="recentScreencasts"
                        action={
                            <SectionLink href={screencastsHref}>
                                {t('dashboard.screencasts.all')}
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
                        title={t('dashboard.usage.websites')}
                        slot="summary"
                    >
                        <UsageListSection
                            items={UNAVAILABLE_METRICS.topUsage}
                            emptyTitle={t('dashboard.usage.noUsage')}
                            emptyBody={t('dashboard.usage.noUsageBody')}
                            quietBody={quietBody}
                        />
                    </SectionCard>
                    <SectionCard
                        title={t('dashboard.usage.unproductive')}
                        slot="summary"
                    >
                        <UsageListSection
                            items={UNAVAILABLE_METRICS.topUnproductiveUsage}
                            tone="danger"
                            emptyIcon={ShieldCheck}
                            emptyFramed={false}
                            emptyTitle={t('dashboard.usage.noUnproductive')}
                            emptyBody={t('dashboard.usage.noUnproductiveBody')}
                            quietBody={quietBody}
                        />
                    </SectionCard>
                    <SectionCard
                        title={t('dashboard.usage.unrated')}
                        slot="summary"
                    >
                        <UsageListSection
                            items={UNAVAILABLE_METRICS.topUnratedUsage}
                            tone="neutral"
                            emptyTitle={t('dashboard.usage.noUnrated')}
                            emptyBody={t('dashboard.usage.noUnratedBody')}
                            quietBody={quietBody}
                        />
                    </SectionCard>
                    <SectionCard
                        title={t('dashboard.unusual.title')}
                        slot="unusualActivity"
                    >
                        <UnusualActivitySection period={period} />
                    </SectionCard>
                    <TopProjectsSection
                        centerLabel={t('dashboard.team.centerLabel')}
                        meta={periodLabel}
                        quietBody={quietBody}
                        reportHref={
                            can.organization.manageProjects
                                ? projectsIndex.url({ organization })
                                : undefined
                        }
                    />
                    <SectionCard
                        title={t('dashboard.topTasks.title')}
                        slot="topTasks"
                    >
                        <TopTasksSection quietBody={quietBody} />
                    </SectionCard>
                </div>
            </div>
        </>
    );
}

TeamDashboard.layout = { scene: true };

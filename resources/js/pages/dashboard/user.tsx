import { Head, Link, usePage } from '@inertiajs/react';
import { CalendarDays, ShieldCheck } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import DashboardHeader from '@/components/dashboard/dashboard-header';
import SectionCard, {
    SectionCardHeader,
    SectionLink,
    TileGridSkeleton,
    TimelineSkeleton,
} from '@/components/dashboard/section-card';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import SummaryMetrics from '@/components/dashboard/summary-metrics';
import TopProjectsSection from '@/components/dashboard/top-projects-section';
import TopTasksSection from '@/components/dashboard/top-tasks-section';
import UsageListSection from '@/components/dashboard/usage-list-section';
import RecentScreencastsSection from '@/components/dashboard/user/recent-screencasts-section';
import SummarySection from '@/components/dashboard/user/summary-section';
import TimelineSection, {
    TimelineReadout,
} from '@/components/dashboard/user/timeline-section';
import DashboardWidget from '@/components/dashboard-widget';
import { Card } from '@/components/ui/card';
import { useAutoSaveTimezone } from '@/hooks/use-auto-save-timezone';
import {
    SECTION_CARD_CLASSES,
    UNAVAILABLE_METRICS,
    dashboardPeriodQuery,
    formatPeriodLabel,
    screencastsPeriodQuery,
} from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import {
    exportMethod as dashboardExport,
    index as dashboardIndex,
} from '@/routes/dashboard';
import { index as projectsIndex } from '@/routes/projects';
import { index as screencastsIndex } from '@/routes/screencasts';
import dayRoute from '@/routes/time/day';
import type { Organization } from '@/types';
import type { UserDashboardPageProps } from '@/types/user-dashboard';

type PageProps = UserDashboardPageProps & {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function UserDashboard() {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const {
        organizations,
        currentOrganizationId,
        viewer,
        tracker,
        period,
        window,
        timezone,
        hasStoredTimezone,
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

    const screencastsHref = screencastsIndex.url(
        { organization },
        { query: screencastsPeriodQuery(window) },
    );

    useAutoSaveTimezone(organization, hasStoredTimezone);

    return (
        <>
            <Head title={t('dashboard.page.dashboard')} />

            <div className="flex flex-col gap-4">
                <DashboardHeader
                    current="user"
                    organization={organization}
                    title={viewer.name}
                    context={[
                        viewer.role,
                        viewer.projects.join(', '),
                        periodLabel,
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                    href={dashboardIndex.url({ organization })}
                    exportHref={dashboardExport.url(
                        { organization },
                        { query: dashboardPeriodQuery(period, window) },
                    )}
                    period={period}
                    window={window}
                    timezone={timezone}
                />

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
                    <SummarySection />
                </DashboardWidget>

                {window.isSingleDay ? (
                    <SectionCard
                        title={t('dashboard.timeline.title')}
                        slot="timeline"
                        subtitle={<TimelineReadout timezone={timezone} />}
                        action={
                            <SectionLink
                                href={dayRoute.update.url({ organization })}
                                method="put"
                                as="button"
                                data={{ date: window.endDate }}
                            >
                                {t('dashboard.timeline.report')}
                            </SectionLink>
                        }
                        fallback={<TimelineSkeleton />}
                    >
                        <TimelineSection
                            timezone={timezone}
                            launchUrl={tracker.launchUrl}
                        />
                    </SectionCard>
                ) : (
                    <Card className={SECTION_CARD_CLASSES}>
                        <SectionCardHeader
                            title={t('dashboard.timeline.title')}
                        />
                        <SectionEmptyState
                            icon={CalendarDays}
                            tone="no-results"
                            title={t('dashboard.timeline.oneDayTitle')}
                            body={t('dashboard.timeline.oneDayBody')}
                            action={
                                <Link
                                    href={dashboardIndex.url(
                                        { organization },
                                        { query: { period: 'today' } },
                                    )}
                                    className="inline-flex h-8 items-center rounded-full px-3 text-[13px]/[18px] font-semibold text-foreground transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >
                                    {t('dashboard.timeline.backToToday')}
                                </Link>
                            }
                        />
                    </Card>
                )}

                <SectionCard
                    title={t('dashboard.screencasts.recent')}
                    subtitle={
                        tracker.screencastIntervalMinutes === null
                            ? undefined
                            : t('dashboard.user.capturedEvery', {
                                  count: tracker.screencastIntervalMinutes,
                              })
                    }
                    slot="recentScreencasts"
                    action={
                        <SectionLink href={screencastsHref}>
                            {t('dashboard.screencasts.all')}
                        </SectionLink>
                    }
                    fallback={<TileGridSkeleton />}
                >
                    <RecentScreencastsSection
                        timezone={timezone}
                        organization={organization}
                    />
                </SectionCard>

                <div className="grid grid-cols-[repeat(auto-fit,minmax(min(480px,100%),1fr))] gap-4">
                    <SectionCard
                        title={t('dashboard.usage.websites')}
                        slot="summary"
                    >
                        <UsageListSection
                            items={UNAVAILABLE_METRICS.topUsage}
                            emptyTitle={t('dashboard.usage.noUsage')}
                            emptyBody={t('dashboard.usage.noUsageBody')}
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
                        />
                    </SectionCard>
                    <TopProjectsSection
                        meta={periodLabel}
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
                        <TopTasksSection />
                    </SectionCard>
                </div>
            </div>
        </>
    );
}

UserDashboard.layout = { scene: true };

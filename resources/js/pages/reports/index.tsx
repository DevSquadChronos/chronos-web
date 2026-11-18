import { Head, usePage } from '@inertiajs/react';
import { Users } from 'lucide-react';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import PageHeader from '@/components/page-header';
import ActivityBaselineTab from '@/components/reports/activity-baseline/activity-baseline-tab';
import AppsMeetingsTab from '@/components/reports/apps-meetings-tab';
import EstimatesTab from '@/components/reports/estimates-tab';
import ManualTimeTab from '@/components/reports/manual-time/manual-time-tab';
import OverviewTab from '@/components/reports/overview/overview-tab';
import ReportDateRange from '@/components/reports/report-date-range';
import ReportFilters from '@/components/reports/report-filters';
import ReportTabs from '@/components/reports/report-tabs';
import SuspiciousActivityTab from '@/components/reports/suspicious-activity/suspicious-activity-tab';
import TodayTab from '@/components/reports/today/today-tab';
import { Button } from '@/components/ui/button';
import { useAutoSaveTimezone } from '@/hooks/use-auto-save-timezone';
import { useReportQuery } from '@/hooks/use-report-query';
import { formatDateRange } from '@/lib/calendar';
import { cn } from '@/lib/utils';
import { exportMethod as estimatesExport } from '@/routes/reports/estimates';
import { queue as queueEstimatesExport } from '@/routes/reports/estimates/export';
import type { Organization } from '@/types';
import type { ReportsPageProps } from '@/types/reports';

const TODAY_TAB = 'today';

const ACTIVITY_BASELINE_TAB = 'activity-baseline';

type PageProps = ReportsPageProps & {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function Reports() {
    const {
        organizations,
        currentOrganizationId,
        period,
        tab,
        tabs,
        window,
        timezone,
        hasStoredTimezone,
        filters,
        teamOptions,
        projectOptions,
        personOptions,
        hasPeople,
        estimateGroup,
        estimates,
        estimatesExportLimit,
    } = usePage<PageProps>().props;
    const organization =
        organizations.find(
            (candidate) => candidate.id === currentOrganizationId,
        )?.slug ?? '';
    const activeTabLabel =
        tabs.find((option) => option.value === tab)?.label ?? '';
    const showsDateRange = tab !== TODAY_TAB;

    useAutoSaveTimezone(organization, hasStoredTimezone);

    const {
        query,
        setPreset,
        setRange,
        setTab,
        setEstimateGroup,
        setTeam,
        setPerson,
        setProject,
        clear,
    } = useReportQuery(organization, {
        period,
        startDate: window.startDate,
        endDate: window.endDate,
        tab,
        estimateGroup,
        filters,
    });

    return (
        <>
            <Head title="Reports" />

            <div className="flex flex-col gap-4">
                <PageHeader
                    title="Reports"
                    description="Hours, activity and corrections for the people you manage"
                />

                <div
                    role="toolbar"
                    aria-label="Report filters"
                    className={cn(
                        'flex flex-wrap items-center justify-between gap-3',
                        showsDateRange ? null : 'justify-end',
                    )}
                >
                    {showsDateRange ? (
                        <ReportDateRange
                            window={window}
                            timezone={timezone}
                            onPreset={setPreset}
                            onRange={setRange}
                        />
                    ) : null}

                    <div className="grid min-w-0 grid-cols-2 gap-3 max-sm:w-full sm:flex sm:flex-wrap sm:items-center">
                        <ReportFilters
                            filters={filters}
                            teamOptions={teamOptions}
                            personOptions={personOptions}
                            projectOptions={projectOptions}
                            onTeamChange={setTeam}
                            onPersonChange={setPerson}
                            onProjectChange={setProject}
                        />
                    </div>
                </div>

                <ReportTabs tabs={tabs} value={tab} onChange={setTab}>
                    {hasPeople && tab === 'overview' ? (
                        <OverviewTab
                            organization={organization}
                            query={query}
                            window={window}
                            filters={filters}
                            teamOptions={teamOptions}
                            projectOptions={projectOptions}
                        />
                    ) : tab === TODAY_TAB ? (
                        <TodayTab timezone={timezone} />
                    ) : hasPeople && tab === ACTIVITY_BASELINE_TAB ? (
                        <ActivityBaselineTab
                            organization={organization}
                            query={query}
                        />
                    ) : hasPeople && tab === 'manual-time' ? (
                        <ManualTimeTab
                            organization={organization}
                            query={query}
                        />
                    ) : hasPeople && tab === 'estimates' ? (
                        <EstimatesTab
                            estimates={estimates}
                            periodLabel={formatDateRange(
                                window.startDate,
                                window.endDate,
                            )}
                            exportUrl={estimatesExport.url(
                                { organization },
                                { query },
                            )}
                            queueExportUrl={queueEstimatesExport.url({
                                organization,
                            })}
                            exportQuery={query}
                            exportLimit={estimatesExportLimit}
                            onGroupChange={setEstimateGroup}
                        />
                    ) : hasPeople && tab === 'apps-meetings' ? (
                        <AppsMeetingsTab
                            organization={organization}
                            window={window}
                            query={query}
                        />
                    ) : hasPeople && tab === 'suspicious-activity' ? (
                        <SuspiciousActivityTab />
                    ) : hasPeople ? (
                        <div className="rounded-2xl border border-dashed border-border px-6 py-12 text-center text-sm font-medium text-muted-foreground">
                            {activeTabLabel} data will appear here.
                        </div>
                    ) : (
                        <SectionEmptyState
                            icon={Users}
                            tone="no-results"
                            title="No one matches these filters"
                            body="Change the team, person or project to see data."
                            action={
                                <Button
                                    variant="outline-neutral"
                                    size="sm"
                                    onClick={clear}
                                >
                                    Clear filters
                                </Button>
                            }
                        />
                    )}
                </ReportTabs>
            </div>
        </>
    );
}

Reports.layout = { scene: true };

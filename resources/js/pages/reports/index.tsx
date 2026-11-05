import { Head, usePage } from '@inertiajs/react';
import { Users } from 'lucide-react';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import ManualTimeTab from '@/components/reports/manual-time/manual-time-tab';
import ReportFilters from '@/components/reports/report-filters';
import ReportPeriodTabs from '@/components/reports/report-period-tabs';
import ReportTabs from '@/components/reports/report-tabs';
import TimezoneSelect from '@/components/time/timezone-select';
import { Button } from '@/components/ui/button';
import { useAutoSaveTimezone } from '@/hooks/use-auto-save-timezone';
import { useReportQuery } from '@/hooks/use-report-query';
import { formatDateRange } from '@/lib/calendar';
import type { Organization } from '@/types';
import type { ReportsPageProps } from '@/types/reports';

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
    } = usePage<PageProps>().props;
    const organization =
        organizations.find(
            (candidate) => candidate.id === currentOrganizationId,
        )?.slug ?? '';

    const activeTabLabel =
        tabs.find((option) => option.value === tab)?.label ?? '';

    useAutoSaveTimezone(organization, hasStoredTimezone);

    const { query, setPeriod, setTab, setTeam, setPerson, setProject, clear } =
        useReportQuery(organization, { period, tab, filters });

    return (
        <>
            <Head title="Reports" />

            <div className="flex flex-col gap-5 pt-7 pr-8 pb-7 pl-5 font-sans">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="flex min-w-0 flex-col gap-1">
                        <h1 className="text-3xl/9 font-extrabold tracking-[-0.025em] text-foreground">
                            Reports
                        </h1>
                        <p className="text-sm/5 font-medium text-muted-foreground">
                            Hours, activity and corrections for the people you
                            manage
                        </p>
                    </div>
                </header>

                <div
                    role="toolbar"
                    aria-label="Report filters"
                    className="flex flex-wrap items-start gap-3"
                >
                    <div className="flex min-w-0 flex-wrap items-center gap-3">
                        <ReportFilters
                            filters={filters}
                            teamOptions={teamOptions}
                            personOptions={personOptions}
                            projectOptions={projectOptions}
                            onTeamChange={setTeam}
                            onPersonChange={setPerson}
                            onProjectChange={setProject}
                            onClear={clear}
                        />
                    </div>

                    <div className="ms-auto flex min-w-0 flex-wrap items-center gap-3">
                        <TimezoneSelect
                            organization={organization}
                            timezone={timezone}
                            className="h-10 w-[220px] max-w-full gap-3 rounded-full border-input bg-card pr-3 pl-4 font-medium text-foreground [&>span>svg]:hidden"
                        />
                        <ReportPeriodTabs
                            period={period}
                            onChange={setPeriod}
                        />
                    </div>
                </div>

                <p className="text-sm/5 font-medium text-muted-foreground">
                    {formatDateRange(window.startDate, window.endDate)}
                </p>

                <ReportTabs tabs={tabs} value={tab} onChange={setTab}>
                    {hasPeople && tab === 'manual-time' ? (
                        <ManualTimeTab
                            organization={organization}
                            query={query}
                        />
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

Reports.layout = { fullWidth: true, scene: true };

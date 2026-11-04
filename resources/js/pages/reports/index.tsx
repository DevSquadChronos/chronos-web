import { Head, usePage } from '@inertiajs/react';
import { Users } from 'lucide-react';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import OverviewTab from '@/components/reports/overview/overview-tab';
import ReportDateRangePicker from '@/components/reports/report-date-range-picker';
import ReportFilters from '@/components/reports/report-filters';
import ReportTabs from '@/components/reports/report-tabs';
import { Button } from '@/components/ui/button';
import { useAutoSaveTimezone } from '@/hooks/use-auto-save-timezone';
import { useReportQuery } from '@/hooks/use-report-query';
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

    const { query, setRange, setTab, setTeam, setPerson, setProject, clear } =
        useReportQuery(organization, { period, window, tab, filters });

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
                    className="flex flex-wrap items-center justify-between gap-3"
                >
                    <ReportDateRangePicker
                        startDate={window.startDate}
                        endDate={window.endDate}
                        timezone={timezone}
                        onApply={setRange}
                    />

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

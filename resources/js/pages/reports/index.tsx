import { Head, usePage } from '@inertiajs/react';
import { Users } from 'lucide-react';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import HoursByProjectSection from '@/components/reports/hours-by-project/hours-by-project-section';
import ReportDateRange from '@/components/reports/report-date-range';
import ReportFilters from '@/components/reports/report-filters';
import ReportTabs from '@/components/reports/report-tabs';
import { Button } from '@/components/ui/button';
import { useAutoSaveTimezone } from '@/hooks/use-auto-save-timezone';
import { useReportQuery } from '@/hooks/use-report-query';
import { exportMethod as hoursByProjectExport } from '@/routes/reports/hours-by-project';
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

    const {
        query,
        setPreset,
        setRange,
        setTab,
        setTeam,
        setPerson,
        setProject,
        clear,
    } = useReportQuery(organization, {
        period,
        startDate: window.startDate,
        endDate: window.endDate,
        tab,
        filters,
    });

    return (
        <>
            <Head title="Reports" />

            <div className="flex flex-col gap-5 pt-7 pr-8 pb-7 pl-5 font-sans">
                <header className="flex flex-col gap-1">
                    <h1 className="text-3xl/9 font-extrabold tracking-[-0.025em] text-foreground">
                        Reports
                    </h1>
                    <p className="text-sm/5 font-medium text-muted-foreground">
                        Hours, activity and corrections for the people you
                        manage
                    </p>
                </header>

                <div
                    role="toolbar"
                    aria-label="Report filters"
                    className="flex flex-wrap items-center justify-between gap-3"
                >
                    <ReportDateRange
                        window={window}
                        timezone={timezone}
                        onPreset={setPreset}
                        onRange={setRange}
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
                        />
                    </div>
                </div>

                <ReportTabs tabs={tabs} value={tab} onChange={setTab}>
                    {hasPeople && tab === 'overview' ? (
                        <HoursByProjectSection
                            window={window}
                            exportHref={(group) =>
                                hoursByProjectExport.url(
                                    { organization },
                                    { query: { ...query, group } },
                                )
                            }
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

import { Head, usePage } from '@inertiajs/react';
import PageHeader from '@/components/page-header';
import ReportDateRange from '@/components/reports/report-date-range';
import ReportFilters from '@/components/reports/report-filters';
import ReportTabContent from '@/components/reports/report-tab-content';
import ReportTabs from '@/components/reports/report-tabs';
import TimezoneSelect from '@/components/time/timezone-select';
import { useReportQuery } from '@/hooks/use-report-query';
import { TODAY_TAB } from '@/lib/reports';
import { cn } from '@/lib/utils';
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
                        <TimezoneSelect
                            organization={organization}
                            timezone={timezone}
                            className="col-span-2 h-10 w-[220px] max-w-full gap-3 rounded-full border-input bg-card pr-3 pl-4 font-medium text-foreground sm:col-span-1 [&>span>svg]:hidden"
                        />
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
                    <ReportTabContent
                        tab={tab}
                        activeTabLabel={activeTabLabel}
                        hasPeople={hasPeople}
                        organization={organization}
                        query={query}
                        window={window}
                        timezone={timezone}
                        filters={filters}
                        teamOptions={teamOptions}
                        projectOptions={projectOptions}
                        estimates={estimates}
                        estimatesExportLimit={estimatesExportLimit}
                        onEstimateGroupChange={setEstimateGroup}
                        onClearFilters={clear}
                    />
                </ReportTabs>
            </div>
        </>
    );
}

Reports.layout = { scene: true };

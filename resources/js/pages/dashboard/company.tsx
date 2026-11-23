import { Head, usePage } from '@inertiajs/react';
import FocusCard from '@/components/dashboard/company/focus-card';
import KpiCards from '@/components/dashboard/company/kpi-cards';
import ManualTimeCard from '@/components/dashboard/company/manual-time-card';
import OverworkCard from '@/components/dashboard/company/overwork-card';
import PlaceholderCard from '@/components/dashboard/company/placeholder-card';
import RiskSection from '@/components/dashboard/company/risk-section';
import TeamSelect from '@/components/dashboard/company/team-select';
import TimeAllocationCard from '@/components/dashboard/company/time-allocation-card';
import TimeByProjectTable from '@/components/dashboard/company/time-by-project-table';
import UtilizationCard from '@/components/dashboard/company/utilization-card';
import DashboardHeader from '@/components/dashboard/dashboard-header';
import GetStartedCard from '@/components/get-started-card';
import {
    COMPANY_PERIOD_OPTIONS,
    dashboardPeriodQuery,
    reportsPeriodQuery,
} from '@/lib/dashboard';
import { company as companyDashboard } from '@/routes/dashboard';
import type { Organization } from '@/types';
import type { CompanyDashboardPageProps } from '@/types/company-dashboard';

type PageProps = CompanyDashboardPageProps & {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

const DAY_MONTH = new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
    timeZone: 'UTC',
});
const DAY_MONTH_YEAR = new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});

function formatRange(start: string, end: string): string {
    const endLabel = DAY_MONTH_YEAR.format(new Date(`${end}T00:00:00Z`));

    return start === end
        ? endLabel
        : `${DAY_MONTH.format(new Date(`${start}T00:00:00Z`))} – ${endLabel}`;
}

function SectionTitle({ children }: Readonly<{ children: string }>) {
    return (
        <h2 className="text-xl font-bold tracking-[-0.01em] text-foreground">
            {children}
        </h2>
    );
}

export default function CompanyDashboard() {
    const {
        organizations,
        currentOrganizationId,
        companyName,
        period,
        window,
        previous,
        timezone,
        filters,
        roles,
    } = usePage<PageProps>().props;
    const organization =
        organizations.find(
            (candidate) => candidate.id === currentOrganizationId,
        )?.slug ?? '';
    const periodQuery = dashboardPeriodQuery(period, window);
    const reportsQuery = reportsPeriodQuery(window);
    const filterQuery: Record<string, string> =
        filters.role === null ? {} : { role: filters.role };

    return (
        <>
            <Head title="Company overview" />

            <div className="flex flex-col gap-8 font-sans">
                <DashboardHeader
                    current="company"
                    organization={organization}
                    title="Company overview"
                    context={`${companyName} · ${formatRange(window.startDate, window.endDate)} · compared with ${formatRange(previous.startDate, previous.endDate)}`}
                    href={companyDashboard.url({ organization })}
                    query={filterQuery}
                    period={period}
                    periodOptions={COMPANY_PERIOD_OPTIONS}
                    window={window}
                    timezone={timezone}
                >
                    <TeamSelect
                        href={companyDashboard.url({ organization })}
                        query={{ ...periodQuery, ...filterQuery }}
                        roles={roles}
                        value={filters.role}
                    />
                </DashboardHeader>

                <GetStartedCard />

                <section className="flex flex-col gap-4">
                    <SectionTitle>Where time went</SectionTitle>
                    <KpiCards />
                    <div className="grid grid-cols-1 gap-4 @min-[1100px]:grid-cols-2">
                        <TimeByProjectTable />
                        <TimeAllocationCard />
                    </div>
                </section>

                <section className="flex flex-col gap-4">
                    <SectionTitle>Team health and effectiveness</SectionTitle>
                    <div className="grid grid-cols-1 gap-4 @min-[1100px]:grid-cols-2">
                        <UtilizationCard />
                        <PlaceholderCard
                            title="Productive time trend"
                            subtitle="Share of tracked time on productive apps and sites · last 8 weeks"
                        />
                        <OverworkCard
                            organization={organization}
                            query={{ ...periodQuery, ...filterQuery }}
                            reportsQuery={reportsQuery}
                        />
                        <ManualTimeCard
                            organization={organization}
                            query={{ ...periodQuery, ...filterQuery }}
                            reportsQuery={reportsQuery}
                        />
                        <FocusCard />
                    </div>
                </section>

                <section className="flex flex-col gap-4">
                    <SectionTitle>Risk and security</SectionTitle>
                    <RiskSection
                        organization={organization}
                        query={{ ...periodQuery, ...filterQuery }}
                    />
                </section>
            </div>
        </>
    );
}

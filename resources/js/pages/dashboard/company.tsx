import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import FocusCard from '@/components/dashboard/company/focus-card';
import KpiCards from '@/components/dashboard/company/kpi-cards';
import ManualTimeCard from '@/components/dashboard/company/manual-time-card';
import NeedsAttentionCard from '@/components/dashboard/company/needs-attention-card';
import OverworkCard from '@/components/dashboard/company/overwork-card';
import PlaceholderCard from '@/components/dashboard/company/placeholder-card';
import RiskSection from '@/components/dashboard/company/risk-section';
import TeamSelect from '@/components/dashboard/company/team-select';
import TimeAllocationCard from '@/components/dashboard/company/time-allocation-card';
import TimeByProjectTable from '@/components/dashboard/company/time-by-project-table';
import UtilizationCard from '@/components/dashboard/company/utilization-card';
import DashboardHeader from '@/components/dashboard/dashboard-header';
import GetStartedCard from '@/components/get-started-card';
import { formatDateRange } from '@/lib/calendar';
import {
    COMPANY_PERIOD_OPTIONS,
    dashboardPeriodQuery,
    reportsPeriodQuery,
} from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { company as companyDashboard } from '@/routes/dashboard';
import type { Organization } from '@/types';
import type { CompanyDashboardPageProps } from '@/types/company-dashboard';

type PageProps = CompanyDashboardPageProps & {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

function SectionTitle({ children }: Readonly<{ children: string }>) {
    return (
        <h2 className="text-xl font-bold tracking-[-0.01em] text-foreground">
            {children}
        </h2>
    );
}

export default function CompanyDashboard() {
    const { t } = useTranslation();
    const { locale } = useFormat();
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
        can,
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
            <Head title={t('Company overview')} />

            <div className="flex flex-col gap-8 font-sans">
                <DashboardHeader
                    current="company"
                    organization={organization}
                    title={t('Company overview')}
                    context={t(
                        '{{company}} · {{range}} · compared with {{previous}}',
                        {
                            company: companyName,
                            range: formatDateRange(
                                window.startDate,
                                window.endDate,
                                true,
                                locale,
                            ),
                            previous: formatDateRange(
                                previous.startDate,
                                previous.endDate,
                                true,
                                locale,
                            ),
                        },
                    )}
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
                    <SectionTitle>{t('Where time went')}</SectionTitle>
                    <KpiCards />
                    <div className="grid grid-cols-1 gap-4 @min-[1100px]:grid-cols-2">
                        <TimeByProjectTable />
                        <TimeAllocationCard />
                    </div>
                </section>

                <section className="flex flex-col gap-4">
                    <SectionTitle>
                        {t('Team health and effectiveness')}
                    </SectionTitle>
                    <div className="grid grid-cols-1 gap-4 @min-[1100px]:grid-cols-2">
                        <UtilizationCard />
                        <PlaceholderCard
                            title={t('Productive time trend')}
                            subtitle={t(
                                'Share of tracked time on productive apps and sites · last 8 weeks',
                            )}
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
                    <NeedsAttentionCard organization={organization} />
                </section>

                {can.organization.viewSecurityEvents && (
                    <section className="flex flex-col gap-4">
                        <SectionTitle>{t('Risk and security')}</SectionTitle>
                        <RiskSection
                            organization={organization}
                            query={{ ...periodQuery, ...filterQuery }}
                        />
                    </section>
                )}
            </div>
        </>
    );
}

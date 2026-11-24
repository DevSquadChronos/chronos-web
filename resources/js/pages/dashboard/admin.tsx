import { Head, usePage } from '@inertiajs/react';
import {
    Camera,
    Clock,
    FolderKanban,
    Hourglass,
    TrendingUp,
    Users,
} from 'lucide-react';
import { useTranslation } from 'react-i18next';
import ActiveProjectsValue from '@/components/dashboard/admin/active-projects-value';
import DailyAverageValue from '@/components/dashboard/admin/daily-average-value';
import DashboardFilterBar from '@/components/dashboard/admin/filter-bar';
import HoursPerDayChart from '@/components/dashboard/admin/hours-per-day-chart';
import IdleTimeValue from '@/components/dashboard/admin/idle-time-value';
import DashboardRangeTabs from '@/components/dashboard/admin/range-tabs';
import ScreenshotsValue from '@/components/dashboard/admin/screenshots-value';
import DashboardStatCard from '@/components/dashboard/admin/stat-card';
import TeamActivityList from '@/components/dashboard/admin/team-activity-list';
import TeamMembersValue from '@/components/dashboard/admin/team-members-value';
import TimeByProjectChart from '@/components/dashboard/admin/time-by-project-chart';
import TotalTrackedValue from '@/components/dashboard/admin/total-tracked-value';
import DashboardSwitcher from '@/components/dashboard/dashboard-switcher';
import GetStartedCard from '@/components/get-started-card';
import PageHeader from '@/components/page-header';
import { useAdminDashboardView } from '@/hooks/use-admin-dashboard-view';
import { formatDateSpan } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { resolveDateRange } from '@/lib/resolve-date-range';
import { cn } from '@/lib/utils';
import type { Organization } from '@/types';
import type {
    DashboardFilters,
    DashboardRange,
    DashboardScope,
} from '@/types/admin-dashboard';
import type { PersonOptionGroups } from '@/types/dashboard';
import type { RoleOption } from '@/types/members';
import type { ProjectOption } from '@/types/projects';

type PageProps = {
    range: DashboardRange;
    scope: DashboardScope;
    filters: DashboardFilters;
    projectOptions: ProjectOption[];
    roleOptions: RoleOption[];
    personOptions: PersonOptionGroups;
    canFilterByPerson: boolean;
    canFilterByRole: boolean;
    organizations: Organization[];
    currentOrganizationId: number | null;
};

const SCOPE_SUBTITLE_KEYS: Record<DashboardScope, string> = {
    organization: 'dashboard.admin.scope.organization',
    projects: 'dashboard.admin.scope.projects',
    self: 'dashboard.admin.scope.self',
};

export default function AdminDashboard() {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const {
        range: initialRange,
        scope,
        filters: initialFilters,
        projectOptions,
        roleOptions,
        personOptions,
        canFilterByPerson,
        canFilterByRole,
        organizations,
        currentOrganizationId,
    } = usePage<PageProps>().props;
    const organization =
        organizations.find(
            (candidate) => candidate.id === currentOrganizationId,
        )?.slug ?? '';
    const { range, filters, selectRange, setFilter, clearFilters } =
        useAdminDashboardView(
            { range: initialRange, filters: initialFilters },
            scope,
        );
    const showsOtherPeople = scope !== 'self';
    const { startDate, endDate } = resolveDateRange(range);

    return (
        <>
            <Head title={t('dashboard.page.dashboard')} />

            <PageHeader
                title={t('dashboard.page.admin')}
                description={t(SCOPE_SUBTITLE_KEYS[scope], { count: range })}
                badges={
                    <DashboardSwitcher
                        current="admin"
                        organization={organization}
                    />
                }
                actions={
                    <DashboardRangeTabs
                        range={range}
                        onRangeChange={selectRange}
                    />
                }
            />

            <GetStartedCard />

            <DashboardFilterBar
                filters={filters}
                projectOptions={projectOptions}
                roleOptions={roleOptions}
                personOptions={personOptions}
                canFilterByPerson={canFilterByPerson}
                canFilterByRole={canFilterByRole}
                onFilterChange={setFilter}
                onClearFilters={clearFilters}
                daysLabel={formatDateSpan(startDate, endDate, locale)}
            />

            <div
                className={cn(
                    'grid grid-cols-1 gap-4 @min-[480px]:grid-cols-2',
                    showsOtherPeople
                        ? '@min-[1024px]:grid-cols-3 @min-[1280px]:grid-cols-6'
                        : '@min-[1024px]:grid-cols-4',
                )}
            >
                <DashboardStatCard
                    slot="totalTracked"
                    icon={Clock}
                    label={t('dashboard.admin.stats.totalTracked')}
                >
                    <TotalTrackedValue />
                </DashboardStatCard>
                <DashboardStatCard
                    slot="dailyAverage"
                    icon={TrendingUp}
                    label={t('dashboard.admin.stats.dailyAverage')}
                >
                    <DailyAverageValue />
                </DashboardStatCard>
                {showsOtherPeople ? (
                    <DashboardStatCard
                        slot="activeProjects"
                        icon={FolderKanban}
                        label={t('dashboard.admin.stats.activeProjects')}
                        highlighted
                    >
                        <ActiveProjectsValue />
                    </DashboardStatCard>
                ) : null}
                <DashboardStatCard
                    slot="screenshots"
                    icon={Camera}
                    label={t('dashboard.admin.stats.screenshots')}
                >
                    <ScreenshotsValue />
                </DashboardStatCard>
                <DashboardStatCard
                    slot="idleTime"
                    icon={Hourglass}
                    label={t('dashboard.admin.stats.idleTime')}
                >
                    <IdleTimeValue />
                </DashboardStatCard>
                {showsOtherPeople ? (
                    <DashboardStatCard
                        slot="teamMembers"
                        icon={Users}
                        label={t('dashboard.admin.stats.teamMembers')}
                    >
                        <TeamMembersValue />
                    </DashboardStatCard>
                ) : null}
            </div>

            <div className="grid grid-cols-1 gap-4 @min-[1024px]:grid-cols-2">
                <HoursPerDayChart
                    title={t('dashboard.admin.charts.hoursPerDay')}
                />
                <TimeByProjectChart
                    title={t('dashboard.admin.charts.byProject')}
                />
            </div>

            {showsOtherPeople ? (
                <TeamActivityList
                    title={t('dashboard.admin.charts.teamActivity')}
                />
            ) : null}
        </>
    );
}

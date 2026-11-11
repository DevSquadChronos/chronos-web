import { Head, usePage } from '@inertiajs/react';
import {
    Camera,
    Clock,
    FolderKanban,
    Hourglass,
    TrendingUp,
    Users,
} from 'lucide-react';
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
import { useAdminDashboardView } from '@/hooks/use-admin-dashboard-view';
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

const SCOPE_SUBTITLES: Record<DashboardScope, string> = {
    organization: "Everyone's tracked time",
    projects: "Your projects' tracked time",
    self: 'Your tracked time',
};

export default function AdminDashboard() {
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
    const { label } = resolveDateRange(range);

    return (
        <>
            <Head title="Dashboard" />

            <div className="flex flex-col gap-6 @min-[1024px]:flex-row @min-[1024px]:items-end @min-[1024px]:justify-between">
                <div className="flex flex-col gap-4">
                    <div>
                        <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                            <h1 className="text-2xl font-bold">
                                Admin dashboard
                            </h1>
                            <DashboardSwitcher
                                current="admin"
                                organization={organization}
                            />
                        </div>
                        <p className="mt-2 text-muted-foreground">
                            {SCOPE_SUBTITLES[scope]} over the last {range} days.
                        </p>
                    </div>
                </div>

                <DashboardRangeTabs
                    range={range}
                    onRangeChange={selectRange}
                    className="w-full @min-[1024px]:w-fit"
                />
            </div>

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
                daysLabel={label}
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
                    label="Total tracked"
                >
                    <TotalTrackedValue />
                </DashboardStatCard>
                <DashboardStatCard
                    slot="dailyAverage"
                    icon={TrendingUp}
                    label="Daily average"
                >
                    <DailyAverageValue />
                </DashboardStatCard>
                {showsOtherPeople ? (
                    <DashboardStatCard
                        slot="activeProjects"
                        icon={FolderKanban}
                        label="Active projects"
                        highlighted
                    >
                        <ActiveProjectsValue />
                    </DashboardStatCard>
                ) : null}
                <DashboardStatCard
                    slot="screenshots"
                    icon={Camera}
                    label="Screenshots"
                >
                    <ScreenshotsValue />
                </DashboardStatCard>
                <DashboardStatCard
                    slot="idleTime"
                    icon={Hourglass}
                    label="Idle time"
                >
                    <IdleTimeValue />
                </DashboardStatCard>
                {showsOtherPeople ? (
                    <DashboardStatCard
                        slot="teamMembers"
                        icon={Users}
                        label="Team members"
                    >
                        <TeamMembersValue />
                    </DashboardStatCard>
                ) : null}
            </div>

            <div className="grid gap-4 @min-[1024px]:grid-cols-2">
                <HoursPerDayChart title="Hours per day" />
                <TimeByProjectChart title="By project" />
            </div>

            {showsOtherPeople ? (
                <TeamActivityList title="Team activity" />
            ) : null}
        </>
    );
}

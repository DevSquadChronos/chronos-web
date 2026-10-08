import { Head, usePage } from '@inertiajs/react';
import { Camera, Clock, FolderKanban, TrendingUp, Users } from 'lucide-react';
import ActiveProjectsValue from '@/components/dashboard/active-projects-value';
import DailyAverageValue from '@/components/dashboard/daily-average-value';
import DashboardSwitcher from '@/components/dashboard/dashboard-switcher';
import HoursPerDayChart from '@/components/dashboard/hours-per-day-chart';
import ScreenshotsValue from '@/components/dashboard/screenshots-value';
import TeamActivityList from '@/components/dashboard/team-activity-list';
import TeamMembersValue from '@/components/dashboard/team-members-value';
import TimeByProjectChart from '@/components/dashboard/time-by-project-chart';
import TotalTrackedValue from '@/components/dashboard/total-tracked-value';
import DashboardFilterBar from '@/components/dashboard-filter-bar';
import DashboardRangeTabs from '@/components/dashboard-range-tabs';
import DashboardStatCard from '@/components/dashboard-stat-card';
import GetStartedCard from '@/components/get-started-card';
import { useDashboardView } from '@/hooks/use-dashboard-view';
import { resolveDateRange } from '@/lib/resolve-date-range';
import { cn } from '@/lib/utils';
import type { Organization } from '@/types';
import type {
    DashboardFilters,
    DashboardRange,
    DashboardScope,
    PersonOptionGroups,
} from '@/types/dashboard';
import type { RoleOption } from '@/types/members';
import type { ProjectOption } from '@/types/projects';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
    range: DashboardRange;
    scope: DashboardScope;
    filters: DashboardFilters;
    projectOptions: ProjectOption[];
    roleOptions: RoleOption[];
    personOptions: PersonOptionGroups;
    canFilterByPerson: boolean;
    canFilterByRole: boolean;
};

const SCOPE_SUBTITLES: Record<DashboardScope, string> = {
    organization: "Everyone's tracked time",
    projects: "Your projects' tracked time",
    self: 'Your tracked time',
};

export default function Dashboard() {
    const {
        organizations,
        currentOrganizationId,
        range: initialRange,
        scope,
        filters: initialFilters,
        projectOptions,
        roleOptions,
        personOptions,
        canFilterByPerson,
        canFilterByRole,
    } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );
    const { range, filters, selectRange, setFilter, clearFilters } =
        useDashboardView(
            { range: initialRange, filters: initialFilters },
            scope,
        );
    const showsOtherPeople = scope !== 'self';
    const { label } = resolveDateRange(range);

    return (
        <>
            <Head title="Dashboard" />

            <div className="flex flex-col gap-6 @min-[1024px]:flex-row @min-[1024px]:items-end @min-[1024px]:justify-between">
                <div>
                    <DashboardSwitcher
                        current="team"
                        canViewTeam
                        organization={currentOrganization?.slug ?? ''}
                    />
                    <p className="mt-2 text-muted-foreground">
                        {SCOPE_SUBTITLES[scope]} over the last {range} days.
                    </p>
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
                        ? '@min-[1024px]:grid-cols-5'
                        : '@min-[1024px]:grid-cols-3',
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

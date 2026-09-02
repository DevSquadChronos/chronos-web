import { Head, usePage } from '@inertiajs/react';
import { Camera, Clock, FolderKanban, TrendingUp } from 'lucide-react';
import ActiveProjectsValue from '@/components/dashboard/active-projects-value';
import DailyAverageValue from '@/components/dashboard/daily-average-value';
import ScreenshotsValue from '@/components/dashboard/screenshots-value';
import TimeByRoleList from '@/components/dashboard/time-by-role-list';
import TotalTrackedValue from '@/components/dashboard/total-tracked-value';
import DashboardFilterBar from '@/components/dashboard-filter-bar';
import DashboardStatCard from '@/components/dashboard-stat-card';
import DashboardTrackerPanel from '@/components/dashboard-tracker-panel';
import GetStartedCard from '@/components/get-started-card';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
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

            <div className="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h1 className="text-2xl font-bold">
                        {currentOrganization?.name}
                    </h1>
                    <p className="mt-2 text-muted-foreground">
                        {SCOPE_SUBTITLES[scope]} over the last {range} days.
                    </p>
                </div>

                <Tabs
                    value={String(range)}
                    onValueChange={(value) =>
                        selectRange(Number(value) as DashboardRange)
                    }
                >
                    <TabsList className="w-full lg:w-fit">
                        <TabsTrigger value="7">7 days</TabsTrigger>
                        <TabsTrigger value="14">14 days</TabsTrigger>
                        <TabsTrigger value="30">30 days</TabsTrigger>
                    </TabsList>
                </Tabs>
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
                    'grid grid-cols-2 gap-4',
                    showsOtherPeople ? 'lg:grid-cols-4' : 'lg:grid-cols-3',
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
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <DashboardTrackerPanel
                    slot="hoursPerDay"
                    title="Hours per day"
                    dayCount={range}
                />
                <DashboardTrackerPanel
                    slot="timeByProject"
                    title="By project"
                />
            </div>

            {showsOtherPeople ? <TimeByRoleList title="Time by role" /> : null}
        </>
    );
}

import { Head, usePage } from '@inertiajs/react';
import { Camera, Clock, TrendingUp, Users } from 'lucide-react';
import DashboardFilterBar from '@/components/dashboard-filter-bar';
import DashboardStatCard from '@/components/dashboard-stat-card';
import DashboardTrackerPanel from '@/components/dashboard-tracker-panel';
import GetStartedCard from '@/components/get-started-card';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useDashboardFilters } from '@/hooks/use-dashboard-filters';
import type { DashboardRange } from '@/hooks/use-dashboard-range';
import { useDashboardRange } from '@/hooks/use-dashboard-range';
import { resolveDateRange } from '@/lib/resolve-date-range';
import type { Organization } from '@/types';
import type { DashboardFilters, PersonOptionGroups } from '@/types/dashboard';
import type { RoleOption } from '@/types/members';
import type { ProjectOption } from '@/types/projects';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
    range: DashboardRange;
    filters: DashboardFilters;
    projectOptions: ProjectOption[];
    roleOptions: RoleOption[];
    personOptions: PersonOptionGroups;
    canFilterByPerson: boolean;
    canFilterByRole: boolean;
};

export default function Dashboard() {
    const {
        organizations,
        currentOrganizationId,
        range: initialRange,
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
    const { range, selectRange } = useDashboardRange(initialRange);
    const { filters, setFilter, clearFilters } =
        useDashboardFilters(initialFilters);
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
                        Everyone's tracked time over the last {range} days.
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

            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <DashboardStatCard
                    icon={Clock}
                    label="Total tracked"
                    value="0m"
                />
                <DashboardStatCard
                    icon={TrendingUp}
                    label="Daily average"
                    value="0m"
                />
                <DashboardStatCard icon={Users} label="Members" value="1" />
                <DashboardStatCard
                    icon={Camera}
                    label="Screenshots"
                    value="0"
                />
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <DashboardTrackerPanel title="Hours per day" dayCount={range} />
                <DashboardTrackerPanel title="By project" />
            </div>

            <DashboardTrackerPanel title="Time by person" />
        </>
    );
}

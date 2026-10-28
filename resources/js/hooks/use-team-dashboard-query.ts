import { router } from '@inertiajs/react';
import { useMemo } from 'react';
import { dashboardPeriodQuery } from '@/lib/dashboard';
import { team as teamDashboard } from '@/routes/dashboard';
import type {
    DashboardPeriod,
    DashboardWindow,
    TeamDashboardFilters,
} from '@/types/dashboard';

type DashboardQuery = Record<string, string | string[]>;

type VisitOptions = NonNullable<Parameters<typeof router.get>[2]>;

type Options = {
    period: DashboardPeriod;
    window: Readonly<DashboardWindow>;
    filters: Readonly<TeamDashboardFilters>;
};

function withoutEmpty(query: DashboardQuery): DashboardQuery {
    return Object.fromEntries(
        Object.entries(query).filter(([, value]) => value.length > 0),
    );
}

export function useTeamDashboardQuery(
    organization: string,
    { period, window, filters }: Options,
) {
    const periodQuery = useMemo(
        () => dashboardPeriodQuery(period, window),
        [period, window],
    );

    const filterQuery = useMemo(
        () =>
            withoutEmpty({
                people: filters.people,
                project: filters.projects,
                role: filters.roles,
            }),
        [filters],
    );

    const query = useMemo(
        () => ({ ...periodQuery, ...filterQuery }),
        [periodQuery, filterQuery],
    );

    const visit = (next: DashboardQuery, options: VisitOptions = {}) => {
        router.get(teamDashboard.url({ organization }), withoutEmpty(next), {
            preserveScroll: true,
            replace: true,
            ...options,
        });
    };

    return {
        query,
        filterQuery,
        setPeople: (people: string[]) =>
            visit({ ...query, people }, { preserveState: true }),
        setProjects: (projects: string[]) =>
            visit({ ...periodQuery, project: projects, role: filters.roles }),
        setRoles: (roles: string[]) =>
            visit({ ...periodQuery, project: filters.projects, role: roles }),
        clear: () => visit(periodQuery),
    };
}

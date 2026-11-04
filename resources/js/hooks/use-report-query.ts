import { router } from '@inertiajs/react';
import { useMemo } from 'react';
import { index as reportsIndex } from '@/routes/reports';
import type { DashboardWindow } from '@/types/dashboard';
import type { ReportFilters, ReportPeriod } from '@/types/reports';

type ReportQuery = Record<string, string | string[]>;

type VisitOptions = NonNullable<Parameters<typeof router.get>[2]>;

export type ReportRange =
    | { period: ReportPeriod }
    | { start: string; end: string };

type Options = {
    period: ReportPeriod | null;
    window: Readonly<DashboardWindow>;
    tab: string;
    filters: Readonly<ReportFilters>;
};

function withoutEmpty(query: ReportQuery): ReportQuery {
    return Object.fromEntries(
        Object.entries(query).filter(([, value]) => value.length > 0),
    );
}

function listOf(value: string | null): string[] {
    return value === null ? [] : [value];
}

export function useReportQuery(
    organization: string,
    { period, window, tab, filters }: Options,
) {
    const range = useMemo<ReportRange>(
        () =>
            period === null
                ? { start: window.startDate, end: window.endDate }
                : { period },
        [period, window.startDate, window.endDate],
    );

    const filterQuery = useMemo<ReportQuery>(
        () => ({
            tab,
            team: filters.teams,
            person: filters.people,
            project: filters.projects,
        }),
        [tab, filters],
    );

    const query = useMemo<ReportQuery>(
        () => ({ ...range, ...filterQuery }),
        [range, filterQuery],
    );

    const visit = (next: ReportQuery, options: VisitOptions = {}) => {
        router.get(reportsIndex.url({ organization }), withoutEmpty(next), {
            preserveScroll: true,
            replace: true,
            ...options,
        });
    };

    return {
        query,
        setRange: (next: ReportRange) => visit({ ...next, ...filterQuery }),
        setTab: (next: string) => visit({ ...query, tab: next }),
        setTeam: (team: string | null) =>
            visit({ ...query, team: listOf(team) }),
        setPerson: (person: string | null) =>
            visit({ ...query, person: listOf(person) }),
        setProject: (project: string | null) =>
            visit({ ...query, project: listOf(project) }),
        clear: () => visit({ ...range, tab }),
    };
}

import { router } from '@inertiajs/react';
import { useMemo } from 'react';
import { index as reportsIndex } from '@/routes/reports';
import type { ReportFilters, ReportPeriod } from '@/types/reports';

type ReportQuery = Record<string, string | string[]>;

type VisitOptions = NonNullable<Parameters<typeof router.get>[2]>;

type Options = {
    period: ReportPeriod;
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
    { period, tab, filters }: Options,
) {
    const query = useMemo<ReportQuery>(
        () => ({
            period,
            tab,
            team: filters.teams,
            person: filters.people,
            project: filters.projects,
        }),
        [period, tab, filters],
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
        setPeriod: (next: ReportPeriod) => visit({ ...query, period: next }),
        setTab: (next: string) => visit({ ...query, tab: next }),
        setTeam: (team: string | null) =>
            visit({ ...query, team: listOf(team) }),
        setPerson: (person: string | null) =>
            visit({ ...query, person: listOf(person) }),
        setProject: (project: string | null) =>
            visit({ ...query, project: listOf(project) }),
        clear: () => visit({ period, tab }),
    };
}

import { router } from '@inertiajs/react';
import { useMemo } from 'react';
import { index as reportsIndex } from '@/routes/reports';
import type {
    EstimateGroup,
    ReportFilters,
    ReportPeriod,
    ReportPreset,
} from '@/types/reports';

type ReportQuery = Record<string, string | string[]>;

type VisitOptions = NonNullable<Parameters<typeof router.get>[2]>;

type Options = {
    period: ReportPeriod;
    startDate: string;
    endDate: string;
    tab: string;
    estimateGroup: EstimateGroup;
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
    { period, startDate, endDate, tab, estimateGroup, filters }: Options,
) {
    const filterQuery = useMemo<ReportQuery>(
        () => ({
            tab,
            ...(tab === 'estimates' && { estimate_group: estimateGroup }),
            team: filters.teams,
            person: filters.people,
            project: filters.projects,
        }),
        [tab, estimateGroup, filters],
    );

    const query = useMemo<ReportQuery>(
        () =>
            period === 'range'
                ? { ...filterQuery, period, start: startDate, end: endDate }
                : { ...filterQuery, period },
        [filterQuery, period, startDate, endDate],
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
        setPreset: (preset: ReportPreset) =>
            visit({ ...filterQuery, period: preset }),
        setRange: (start: string, end: string) =>
            visit({ ...filterQuery, period: 'range', start, end }),
        setTab: (next: string) => visit({ ...query, tab: next }),
        setEstimateGroup: (group: EstimateGroup) =>
            visit(
                { ...query, estimate_group: group },
                { only: ['estimates', 'estimateGroup'], preserveState: true },
            ),
        setTeam: (team: string | null) =>
            visit({ ...query, team: listOf(team) }),
        setPerson: (person: string | null) =>
            visit({ ...query, person: listOf(person) }),
        setProject: (project: string | null) =>
            visit({ ...query, project: listOf(project) }),
        clear: () => visit({ ...query, team: [], person: [], project: [] }),
    };
}

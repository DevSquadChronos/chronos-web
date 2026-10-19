import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { dashboardSlotsFor } from '@/lib/admin-dashboard-slots';
import type {
    DashboardFilters,
    DashboardRange,
    DashboardScope,
} from '@/types/admin-dashboard';

const RANGE_STORAGE_KEY = 'dashboard-range';
const FILTERS_STORAGE_KEY = 'dashboard-filters';
const VALID_RANGES: readonly DashboardRange[] = [7, 14, 30];
const FILTER_KEYS = ['project', 'role', 'person'] as const;
const ARRAY_FILTER_KEYS = ['projects', 'roles'] as const;
const EMPTY_FILTERS: DashboardFilters = {
    projects: [],
    roles: [],
    person: null,
};

export type DashboardView = {
    readonly range: DashboardRange;
    readonly filters: DashboardFilters;
};

export type UseDashboardViewReturn = DashboardView & {
    readonly selectRange: (range: DashboardRange) => void;
    readonly setFilter: (
        key: keyof DashboardFilters,
        value: string | string[] | null,
    ) => void;
    readonly clearFilters: () => void;
};

function isValidRange(value: number): value is DashboardRange {
    return VALID_RANGES.includes(value as DashboardRange);
}

function isValidFilters(value: unknown): value is DashboardFilters {
    if (typeof value !== 'object' || value === null) {
        return false;
    }

    const candidate = value as Record<string, unknown>;

    const personValid =
        candidate.person === null || typeof candidate.person === 'string';

    const arrayKeysValid = ARRAY_FILTER_KEYS.every(
        (key) =>
            Array.isArray(candidate[key]) &&
            (candidate[key] as unknown[]).every(
                (entry) => typeof entry === 'string',
            ),
    );

    return personValid && arrayKeysValid;
}

function readStoredRange(): DashboardRange | null {
    const stored = Number(localStorage.getItem(RANGE_STORAGE_KEY));

    return isValidRange(stored) ? stored : null;
}

function readStoredFilters(): DashboardFilters | null {
    try {
        const stored = localStorage.getItem(FILTERS_STORAGE_KEY);

        if (!stored) {
            return null;
        }

        const parsed: unknown = JSON.parse(stored);

        return isValidFilters(parsed) ? parsed : null;
    } catch {
        return null;
    }
}

function urlSpecifies(...keys: readonly string[]): boolean {
    const params = new URLSearchParams(window.location.search);
    const paramKeys = Array.from(params.keys());

    return keys.some(
        (key) =>
            params.has(key) ||
            paramKeys.some((paramKey) => paramKey.startsWith(`${key}[`)),
    );
}

function buildQueryData(
    view: DashboardView,
): Record<string, string | number | string[]> {
    const data: Record<string, string | number | string[]> = {
        range: view.range,
    };

    if (view.filters.projects.length > 0) {
        data.project = view.filters.projects;
    }

    if (view.filters.roles.length > 0) {
        data.role = view.filters.roles;
    }

    if (view.filters.person !== null) {
        data.person = view.filters.person;
    }

    return data;
}

function buildQueryString(
    data: Record<string, string | number | string[]>,
): string {
    const params = new URLSearchParams();

    for (const [key, value] of Object.entries(data)) {
        if (Array.isArray(value)) {
            for (const entry of value) {
                params.append(`${key}[]`, entry);
            }
        } else {
            params.append(key, String(value));
        }
    }

    return params.toString();
}

function applyView(view: DashboardView, scope: DashboardScope): void {
    router.cancelAll({ sync: false, prefetch: false });

    localStorage.setItem(RANGE_STORAGE_KEY, String(view.range));
    localStorage.setItem(FILTERS_STORAGE_KEY, JSON.stringify(view.filters));

    const data = { ...buildQueryData(view), teamActivityPage: 1 };

    window.history.replaceState(
        window.history.state,
        '',
        `${window.location.pathname}?${buildQueryString(data)}`,
    );

    router.get(window.location.pathname, data, {
        only: [
            'range',
            'filters',
            'projectOptions',
            'roleOptions',
            'personOptions',
            ...dashboardSlotsFor(scope),
        ],
        reset: ['teamActivity'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function computeInitialView(server: DashboardView): DashboardView {
    return {
        range: urlSpecifies('range')
            ? server.range
            : (readStoredRange() ?? server.range),
        filters: urlSpecifies(...FILTER_KEYS)
            ? server.filters
            : (readStoredFilters() ?? server.filters),
    };
}

function sameArray(a: readonly string[], b: readonly string[]): boolean {
    return a.length === b.length && a.every((value) => b.includes(value));
}

function differs(a: DashboardView, b: DashboardView): boolean {
    return (
        a.range !== b.range ||
        a.filters.person !== b.filters.person ||
        !sameArray(a.filters.projects, b.filters.projects) ||
        !sameArray(a.filters.roles, b.filters.roles)
    );
}

export function useAdminDashboardView(
    server: DashboardView,
    scope: DashboardScope,
): UseDashboardViewReturn {
    const [view, setView] = useState<DashboardView>(server);
    const mountPropsRef = useRef({ server, scope });

    useEffect(() => {
        const { server, scope } = mountPropsRef.current;
        const stored = computeInitialView(server);

        if (differs(stored, server)) {
            applyView(stored, scope);
        }
    }, []);

    const update = (next: DashboardView): void => {
        setView(next);
        applyView(next, scope);
    };

    const selectRange = (range: DashboardRange): void => {
        update({ ...view, range });
    };

    const setFilter = (
        key: keyof DashboardFilters,
        value: string | string[] | null,
    ): void => {
        update({ ...view, filters: { ...view.filters, [key]: value } });
    };

    const clearFilters = (): void => {
        update({ ...view, filters: EMPTY_FILTERS });
    };

    return { ...view, selectRange, setFilter, clearFilters } as const;
}

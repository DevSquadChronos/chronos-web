import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { dashboardSlotsFor } from '@/lib/dashboard-slots';
import type {
    DashboardFilters,
    DashboardRange,
    DashboardScope,
} from '@/types/dashboard';

const RANGE_STORAGE_KEY = 'dashboard-range';
const FILTERS_STORAGE_KEY = 'dashboard-filters';
const VALID_RANGES: readonly DashboardRange[] = [7, 14, 30];
const FILTER_KEYS = ['project', 'role', 'person'] as const;
const EMPTY_FILTERS: DashboardFilters = {
    project: null,
    role: null,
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
        value: string | null,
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

    return FILTER_KEYS.every(
        (key) => candidate[key] === null || typeof candidate[key] === 'string',
    );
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

    return keys.some((key) => params.has(key));
}

function applyView(view: DashboardView, scope: DashboardScope): void {
    localStorage.setItem(RANGE_STORAGE_KEY, String(view.range));
    localStorage.setItem(FILTERS_STORAGE_KEY, JSON.stringify(view.filters));

    const data: Record<string, string | number> = {
        range: view.range,
        teamActivityPage: 1,
    };

    for (const key of FILTER_KEYS) {
        const value = view.filters[key];

        if (value !== null) {
            data[key] = value;
        }
    }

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

function differs(a: DashboardView, b: DashboardView): boolean {
    return (
        a.range !== b.range ||
        FILTER_KEYS.some((key) => a.filters[key] !== b.filters[key])
    );
}

export function useDashboardView(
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
        value: string | null,
    ): void => {
        update({ ...view, filters: { ...view.filters, [key]: value } });
    };

    const clearFilters = (): void => {
        update({ ...view, filters: EMPTY_FILTERS });
    };

    return { ...view, selectRange, setFilter, clearFilters } as const;
}

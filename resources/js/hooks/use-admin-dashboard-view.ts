import { router } from '@inertiajs/react';
import { useState } from 'react';
import { dashboardSlotsFor } from '@/lib/admin-dashboard-slots';
import type {
    DashboardFilters,
    DashboardRange,
    DashboardScope,
} from '@/types/admin-dashboard';

const VIEW_COOKIE = 'dashboard_view';
const VIEW_COOKIE_MAX_AGE = 60 * 60 * 24 * 365;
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

function saveView(view: DashboardView): void {
    const value = encodeURIComponent(
        JSON.stringify({
            range: view.range,
            project: view.filters.projects,
            role: view.filters.roles,
            person: view.filters.person,
        }),
    );

    document.cookie = `${VIEW_COOKIE}=${value};path=/;max-age=${VIEW_COOKIE_MAX_AGE};SameSite=Lax`;
}

function applyView(view: DashboardView, scope: DashboardScope): void {
    router.cancelAll({ sync: false, prefetch: false });

    saveView(view);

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

export function useAdminDashboardView(
    server: DashboardView,
    scope: DashboardScope,
): UseDashboardViewReturn {
    const [view, setView] = useState<DashboardView>(server);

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

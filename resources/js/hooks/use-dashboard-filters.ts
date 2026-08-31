import { router } from '@inertiajs/react';
import { useState } from 'react';
import { DASHBOARD_SLOTS } from '@/lib/dashboard-slots';
import type { DashboardFilters } from '@/types/dashboard';

const STORAGE_KEY = 'dashboard-filters';

export type UseDashboardFiltersReturn = {
    readonly filters: DashboardFilters;
    readonly setFilter: (
        key: keyof DashboardFilters,
        value: string | null,
    ) => void;
    readonly clearFilters: () => void;
};

function isValidFilters(value: unknown): value is DashboardFilters {
    if (typeof value !== 'object' || value === null) {
        return false;
    }

    const candidate = value as Record<string, unknown>;

    return (['project', 'role', 'person'] as const).every(
        (key) => candidate[key] === null || typeof candidate[key] === 'string',
    );
}

function readStoredFilters(): DashboardFilters | null {
    if (typeof globalThis.window === 'undefined') {
        return null;
    }

    try {
        const stored = localStorage.getItem(STORAGE_KEY);

        if (!stored) {
            return null;
        }

        const parsed: unknown = JSON.parse(stored);

        return isValidFilters(parsed) ? parsed : null;
    } catch {
        return null;
    }
}

function applyFilters(filters: DashboardFilters): void {
    if (typeof globalThis.window !== 'undefined') {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(filters));
    }

    const query = Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value !== null),
    );

    router.get(window.location.pathname, query, {
        only: [
            'filters',
            'projectOptions',
            'roleOptions',
            'personOptions',
            ...DASHBOARD_SLOTS,
        ],
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function hasAnyFilterParam(): boolean {
    const params = new URLSearchParams(window.location.search);

    return params.has('project') || params.has('role') || params.has('person');
}

function computeInitialFilters(
    serverFilters: DashboardFilters,
): DashboardFilters {
    if (typeof globalThis.window === 'undefined' || hasAnyFilterParam()) {
        return serverFilters;
    }

    return readStoredFilters() ?? serverFilters;
}

export function useDashboardFilters(
    serverFilters: DashboardFilters,
): UseDashboardFiltersReturn {
    const [filters, setFilters] = useState<DashboardFilters>(() => {
        const initialFilters = computeInitialFilters(serverFilters);

        if (
            initialFilters.project !== serverFilters.project ||
            initialFilters.role !== serverFilters.role ||
            initialFilters.person !== serverFilters.person
        ) {
            applyFilters(initialFilters);
        }

        return initialFilters;
    });

    const setFilter = (
        key: keyof DashboardFilters,
        value: string | null,
    ): void => {
        const nextFilters = { ...filters, [key]: value };
        setFilters(nextFilters);
        applyFilters(nextFilters);
    };

    const clearFilters = (): void => {
        const emptyFilters: DashboardFilters = {
            project: null,
            role: null,
            person: null,
        };
        setFilters(emptyFilters);
        applyFilters(emptyFilters);
    };

    return { filters, setFilter, clearFilters } as const;
}

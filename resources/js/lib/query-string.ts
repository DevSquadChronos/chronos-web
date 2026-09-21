import { router } from '@inertiajs/react';

export type SortDirection = 'asc' | 'desc' | null;

export type QueryValue = string | string[] | null;

export function updateQuery(
    updates: Record<string, QueryValue>,
    resetPageKey: string | null,
    only: string[],
    options?: { preserveUrl?: boolean },
) {
    const params = new URLSearchParams();

    for (const [key, item] of new URLSearchParams(window.location.search)) {
        params.append(key.replace(/\[\d*\]$/, ''), item);
    }

    const arrayKeys = new Set<string>();

    Object.entries(updates).forEach(([key, value]) => {
        params.delete(key);

        if (Array.isArray(value)) {
            arrayKeys.add(key);
            value.forEach((item) => params.append(key, item));
        } else if (value) {
            params.set(key, value);
        }
    });

    if (resetPageKey) {
        params.delete(resetPageKey);
    }

    const query: Record<string, string | string[]> = {};

    for (const key of new Set(params.keys())) {
        const all = params.getAll(key);
        query[key] = all.length > 1 || arrayKeys.has(key) ? all : all[0];
    }

    router.get(window.location.pathname, query, {
        only,
        preserveState: true,
        preserveScroll: true,
        replace: true,
        preserveUrl: options?.preserveUrl ?? false,
    });
}

export function nextSortDirection(current: SortDirection): SortDirection {
    if (current === null) {
        return 'desc';
    }

    if (current === 'desc') {
        return 'asc';
    }

    return null;
}

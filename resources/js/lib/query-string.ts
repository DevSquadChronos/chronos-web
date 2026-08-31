import { router } from '@inertiajs/react';

export type SortDirection = 'asc' | 'desc' | null;

export function updateQuery(
    updates: Record<string, string | null>,
    resetPageKey: string | null,
    only: string[],
) {
    const params = new URLSearchParams(window.location.search);

    Object.entries(updates).forEach(([key, value]) => {
        if (value) {
            params.set(key, value);
        } else {
            params.delete(key);
        }
    });

    if (resetPageKey) {
        params.delete(resetPageKey);
    }

    router.get(window.location.pathname, Object.fromEntries(params), {
        only,
        preserveState: true,
        preserveScroll: true,
        replace: true,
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

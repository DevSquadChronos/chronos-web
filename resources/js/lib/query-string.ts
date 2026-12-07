import { router } from '@inertiajs/react';

export type SortDirection = 'asc' | 'desc' | null;

export type QueryValue = string | string[] | null;

let lastQuery: {
    pathname: string;
    params: URLSearchParams;
    arrayKeys: Set<string>;
} | null = null;

export function updateQuery(
    updates: Record<string, QueryValue>,
    resetPageKey: string | null,
    only: string[],
    options?: {
        preserveUrl?: boolean;
        onStart?: () => void;
        onFinish?: () => void;
        onFailure?: () => void;
    },
) {
    const sameLocation = lastQuery?.pathname === window.location.pathname;
    const params = new URLSearchParams();
    const base = sameLocation
        ? lastQuery!.params
        : new URLSearchParams(window.location.search);
    const arrayKeys = new Set<string>(sameLocation ? lastQuery!.arrayKeys : []);

    for (const [key, item] of base) {
        params.append(key.replace(/\[\d*\]$/, ''), item);
    }

    Object.entries(updates).forEach(([key, value]) => {
        params.delete(key);
        arrayKeys.delete(key);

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

    lastQuery = { pathname: window.location.pathname, params, arrayKeys };

    const query: Record<string, string | string[]> = {};

    for (const key of new Set(params.keys())) {
        const all = params.getAll(key);
        query[key] = all.length > 1 || arrayKeys.has(key) ? all : all[0];
    }

    router.cancelAll();

    router.get(window.location.pathname, query, {
        only,
        preserveState: true,
        preserveScroll: true,
        replace: true,
        preserveUrl: options?.preserveUrl ?? false,
        onStart: options?.onStart,
        onFinish: options?.onFinish,
        ...(options?.onFailure
            ? {
                  onHttpException: failWith(options.onFailure),
                  onNetworkError: failWith(options.onFailure),
              }
            : {}),
    });
}

function failWith(onFailure: () => void) {
    return () => {
        onFailure();

        return false;
    };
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

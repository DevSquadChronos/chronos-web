import { router } from '@inertiajs/react';
import { useState } from 'react';
import { DASHBOARD_SLOTS } from '@/lib/dashboard-slots';

export type DashboardRange = 7 | 14 | 30;

const STORAGE_KEY = 'dashboard-range';
const VALID_RANGES: readonly DashboardRange[] = [7, 14, 30];

export type UseDashboardRangeReturn = {
    readonly range: DashboardRange;
    readonly selectRange: (range: DashboardRange) => void;
};

function isValidRange(value: number): value is DashboardRange {
    return VALID_RANGES.includes(value as DashboardRange);
}

function readStoredRange(): DashboardRange | null {
    if (typeof globalThis.window === 'undefined') {
        return null;
    }

    const stored = Number(localStorage.getItem(STORAGE_KEY));

    return isValidRange(stored) ? stored : null;
}

function applyRange(range: DashboardRange): void {
    if (typeof globalThis.window !== 'undefined') {
        localStorage.setItem(STORAGE_KEY, String(range));
    }

    router.get(
        window.location.pathname,
        { range },
        {
            only: ['range', ...DASHBOARD_SLOTS],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

function computeInitialRange(serverRange: DashboardRange): DashboardRange {
    if (typeof globalThis.window === 'undefined') {
        return serverRange;
    }

    const hasRangeParam = new URLSearchParams(window.location.search).has(
        'range',
    );

    if (hasRangeParam) {
        return serverRange;
    }

    return readStoredRange() ?? serverRange;
}

export function useDashboardRange(
    serverRange: DashboardRange,
): UseDashboardRangeReturn {
    const [range, setRange] = useState<DashboardRange>(() => {
        const initialRange = computeInitialRange(serverRange);

        if (initialRange !== serverRange) {
            applyRange(initialRange);
        }

        return initialRange;
    });

    const selectRange = (nextRange: DashboardRange): void => {
        setRange(nextRange);
        applyRange(nextRange);
    };

    return { range, selectRange } as const;
}

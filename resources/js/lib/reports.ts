import { formatDashboardDuration } from '@/lib/dashboard';
import type { DashboardWindow } from '@/types/dashboard';

const DAY_MONTH = new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
    timeZone: 'UTC',
});

function dayAndMonth(date: string): { day: string; month: string } {
    const parts = DAY_MONTH.formatToParts(new Date(`${date}T00:00:00Z`));

    return {
        day: parts.find((part) => part.type === 'day')?.value ?? '',
        month: parts.find((part) => part.type === 'month')?.value ?? '',
    };
}

/** "19 – 25 Oct", "28 Oct – 3 Nov" or "29 Oct" for a single day. */
export function formatRangeShort(window: Readonly<DashboardWindow>): string {
    const start = dayAndMonth(window.startDate);
    const end = dayAndMonth(window.endDate);

    if (window.isSingleDay) {
        return `${end.day} ${end.month}`;
    }

    return start.month === end.month
        ? `${start.day} – ${end.day} ${end.month}`
        : `${start.day} ${start.month} – ${end.day} ${end.month}`;
}

export function formatPending(seconds: number): string {
    return `${formatDashboardDuration(seconds)} pending`;
}

export function formatWholeHours(seconds: number): string {
    return `${Math.round(seconds / 3600)}h`;
}

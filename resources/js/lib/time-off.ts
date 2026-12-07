import { formatDateRange } from '@/lib/calendar';
import { formatDayLabel } from '@/lib/time-entries';

type Period = {
    readonly date: string;
    readonly endDate: string;
    readonly dayCount: number;
};

export const formatPeriodLabel = (period: Period, timezone: string): string =>
    period.date === period.endDate
        ? formatDayLabel(period.date, timezone)
        : formatDateRange(period.date, period.endDate);

export const formatDayCount = (dayCount: number): string =>
    `${dayCount} ${dayCount === 1 ? 'day' : 'days'}`;

/** Hours as the server words them in messages: 6h, 16h, 7.5h. */
export const formatBalanceHours = (seconds: number): string =>
    `${Math.round((seconds / 3600) * 100) / 100}h`;

export type BalanceShortfall = {
    readonly year: string;
    readonly available: number;
    readonly requested: number;
};

const isWeekend = (date: string): boolean => {
    const [year, month, day] = date.split('-').map(Number);
    const weekday = new Date(Date.UTC(year, month - 1, day)).getUTCDay();

    return weekday === 0 || weekday === 6;
};

/**
 * The first calendar year in which the selected days ask for more than is available, or null.
 * Weekends carry no hours. Mirrors the server check, which stays the source of truth.
 */
export const findBalanceShortfall = (
    dates: readonly string[],
    partialHours: number | null,
    expectedDaySeconds: number,
    available: Readonly<Record<string, number>>,
): BalanceShortfall | null => {
    const requestedByYear = new Map<string, number>();

    for (const date of dates) {
        if (isWeekend(date)) {
            continue;
        }

        const year = date.slice(0, 4);
        const seconds =
            partialHours !== null
                ? Math.round(partialHours * 3600)
                : expectedDaySeconds;

        requestedByYear.set(year, (requestedByYear.get(year) ?? 0) + seconds);
    }

    for (const [year, requested] of [...requestedByYear].sort()) {
        const left = available[year];

        if (left !== undefined && requested > left) {
            return { year, available: left, requested };
        }
    }

    return null;
};

export const describeBalanceShortfall = (
    shortfall: BalanceShortfall,
    partOfDay: boolean,
): string => {
    if (shortfall.available === 0) {
        return `You've used all your time off for ${shortfall.year}. It resets on 1 Jan.`;
    }

    const advice = partOfDay
        ? 'Pick fewer hours.'
        : 'Pick fewer days, or switch to Part of day.';

    return `You have ${formatBalanceHours(shortfall.available)} available and this asks for ${formatBalanceHours(shortfall.requested)}. ${advice}`;
};

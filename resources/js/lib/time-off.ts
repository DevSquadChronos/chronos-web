export type BalanceShortfall = {
    readonly year: string;
    readonly available: number;
    readonly requested: number;
};

export const isWeekend = (date: string): boolean => {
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

    for (const [year, requested] of [...requestedByYear].sort(
        ([a], [b]) => Number(a) - Number(b),
    )) {
        const left = available[year];

        if (left !== undefined && requested > left) {
            return { year, available: left, requested };
        }
    }

    return null;
};

export const countWeekdays = (dates: readonly string[]): number =>
    dates.filter((date) => !isWeekend(date)).length;

/** Whole hours a part of a day may ask for: 1h up to 8h, never more than the day expects. */
export const partOfDayMaxHours = (expectedDaySeconds: number): number =>
    Math.max(1, Math.min(8, Math.floor(expectedDaySeconds / 3600)));

/**
 * How long ago an instant was: null under a minute (shown as "Just now"),
 * then minutes, hours up to 48h, and days, in the given locale.
 */
export const formatRequestedAgo = (
    instant: string,
    locale: string,
): string | null => {
    const minutes = Math.max(
        0,
        Math.floor((Date.now() - new Date(instant).getTime()) / 60_000),
    );
    const relative = new Intl.RelativeTimeFormat(locale, {
        numeric: 'always',
        style: 'narrow',
    });

    if (minutes < 1) {
        return null;
    }

    if (minutes < 60) {
        return relative.format(-minutes, 'minute');
    }

    if (minutes < 60 * 48) {
        return relative.format(-Math.floor(minutes / 60), 'hour');
    }

    return relative.format(-Math.floor(minutes / (60 * 24)), 'day');
};

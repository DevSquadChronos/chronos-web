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

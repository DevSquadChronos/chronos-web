import type { DashboardRange } from '@/hooks/use-dashboard-range';

export type ResolvedDateRange = {
    readonly startDate: Date;
    readonly endDate: Date;
    readonly label: string;
};

const MONTH_ABBREVIATIONS = [
    'JAN',
    'FEB',
    'MAR',
    'APR',
    'MAY',
    'JUN',
    'JUL',
    'AUG',
    'SEP',
    'OCT',
    'NOV',
    'DEC',
];

const formatDay = (date: Date): string =>
    `${MONTH_ABBREVIATIONS[date.getMonth()]} ${date.getDate()}`;

export function resolveDateRange(
    range: DashboardRange,
    today: Date = new Date(),
): ResolvedDateRange {
    const endDate = new Date(
        today.getFullYear(),
        today.getMonth(),
        today.getDate(),
    );

    const startDate = new Date(endDate);
    startDate.setDate(startDate.getDate() - (range - 1));

    return {
        startDate,
        endDate,
        label: `${formatDay(startDate)} — ${formatDay(endDate)}`,
    } as const;
}

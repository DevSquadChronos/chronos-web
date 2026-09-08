import type { DashboardRange } from '@/types/dashboard';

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

const MONTH_ABBREVIATIONS_TITLECASE = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
];

const formatMonthDay = (date: Date): string =>
    `${MONTH_ABBREVIATIONS_TITLECASE[date.getMonth()]} ${date.getDate()}`;

/** "Aug 14 – 20" when the range stays within one month, else "Aug 28 – Sep 3". */
export function formatRangeLabel(start: Date, end: Date): string {
    if (start.getMonth() === end.getMonth()) {
        return `${formatMonthDay(start)} – ${end.getDate()}`;
    }

    return `${formatMonthDay(start)} – ${formatMonthDay(end)}`;
}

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

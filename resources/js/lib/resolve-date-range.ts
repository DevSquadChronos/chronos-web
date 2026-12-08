import { DEFAULT_LOCALE_TAG } from '@/lib/format';
import type { DashboardRange } from '@/types/admin-dashboard';

export type ResolvedDateRange = {
    readonly startDate: Date;
    readonly endDate: Date;
    readonly label: string;
};

const formatDay = (date: Date, locale: string): string =>
    new Intl.DateTimeFormat(locale, {
        month: 'short',
        day: 'numeric',
    }).format(date);

export function formatRangeLabel(
    start: Date,
    end: Date,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    return new Intl.DateTimeFormat(locale, {
        month: 'short',
        day: 'numeric',
    }).formatRange(start, end);
}

export function resolveDateRange(
    range: DashboardRange,
    today: Date = new Date(),
    locale: string = DEFAULT_LOCALE_TAG,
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
        label: `${formatDay(startDate, locale)} — ${formatDay(endDate, locale)}`.toLocaleUpperCase(
            locale,
        ),
    } as const;
}

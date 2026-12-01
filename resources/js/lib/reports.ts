import { DEFAULT_LOCALE_TAG, formatNumber } from '@/lib/format';

export const TODAY_TAB = 'today';

/** Translation keys for the report tabs, matched by the tab value the server sends. */
export const REPORT_TAB_LABEL_KEYS: Readonly<Partial<Record<string, string>>> =
    {
        overview: 'Overview',
        today: 'Today',
        'activity-baseline': 'Activity baseline',
        'apps-meetings': 'Apps & meetings',
        'manual-time': 'Manual time',
        estimates: 'Estimates',
        'suspicious-activity': 'Suspicious activity',
    };

export function formatWholeHours(
    seconds: number,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    return `${formatNumber(Math.round(seconds / 3600), locale)}h`;
}

/** Percentage for a value already expressed in percent, e.g. 62 gives "62%" (or "62 %" in Spanish). */
export function formatPercentage(
    percent: number,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    return formatNumber(percent / 100, locale, {
        style: 'percent',
        maximumFractionDigits: 1,
    });
}

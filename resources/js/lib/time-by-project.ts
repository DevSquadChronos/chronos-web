import { DEFAULT_LOCALE_TAG, formatNumber } from '@/lib/format';

export function formatHours(
    hours: number,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    const fractionDigits = Number.isInteger(hours)
        ? {}
        : { minimumFractionDigits: 1, maximumFractionDigits: 1 };

    return `${formatNumber(hours, locale, fractionDigits)}h`;
}

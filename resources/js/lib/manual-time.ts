import { DEFAULT_LOCALE_TAG, formatNumber } from '@/lib/format';

export const MANUAL_TIME_FRAME_CLASSES =
    'overflow-hidden rounded-2xl border border-border bg-card';

export function formatManualShare(
    share: number | null,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    return share === null
        ? '—'
        : formatNumber(share / 100, locale, {
              style: 'percent',
              minimumFractionDigits: 1,
              maximumFractionDigits: 1,
          });
}

export function formatSignedDuration(
    seconds: number,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    const sign = seconds < 0 ? '-' : '+';
    const absolute = Math.abs(Math.round(seconds));
    const hours = Math.floor(absolute / 3600);
    const minutes = Math.floor((absolute % 3600) / 60);
    const unit = (value: number, name: 'hour' | 'minute'): string =>
        new Intl.NumberFormat(locale, {
            style: 'unit',
            unit: name,
            unitDisplay: 'narrow',
        }).format(value);

    return `${sign}${unit(hours, 'hour')} ${unit(minutes, 'minute')}`;
}

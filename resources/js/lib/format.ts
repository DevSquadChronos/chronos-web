import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

export type AppLocale = 'en' | 'pt' | 'es';

export const LOCALE_TAGS: Readonly<Record<AppLocale, string>> = {
    en: 'en-US',
    pt: 'pt-BR',
    es: 'es-ES',
};

export const DEFAULT_LOCALE_TAG = LOCALE_TAGS.en;

type DateInput = Date | string | number;

export function localeTag(language: string | undefined): string {
    return LOCALE_TAGS[language as AppLocale] ?? DEFAULT_LOCALE_TAG;
}

export function formatDate(
    value: DateInput,
    options: Intl.DateTimeFormatOptions,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    return new Intl.DateTimeFormat(locale, options).format(new Date(value));
}

/**
 * Swaps the thin and narrow no-break spaces some ICU versions put in date
 * ranges ("Jan 5 – 11") for normal spaces, so server-rendered labels match
 * the browser's and hydrate without a mismatch.
 */
export function withPlainSpaces(label: string): string {
    return label.replace(/[\u2009\u202f]/g, ' ');
}

export function formatNumber(
    value: number,
    locale: string = DEFAULT_LOCALE_TAG,
    options?: Intl.NumberFormatOptions,
): string {
    return new Intl.NumberFormat(locale, options).format(value);
}

export function formatUnit(
    unit: 'hour' | 'minute',
    value: number,
    locale: string,
    minimumIntegerDigits = 1,
): string {
    return new Intl.NumberFormat(locale, {
        style: 'unit',
        unit,
        unitDisplay: 'narrow',
        minimumIntegerDigits,
    }).format(value);
}

export type DurationStyle = 'dashboard' | 'compact' | 'full';

/**
 * `dashboard` pads minutes after an hour ("1h 05m") and shortens under a
 * minute ("<1m"); `compact` also drops a zero minutes part ("1h") and does
 * not pad; `full` always shows hours and padded minutes ("0h 05m").
 */
export function formatDuration(
    seconds: number,
    locale: string = DEFAULT_LOCALE_TAG,
    style: DurationStyle = 'dashboard',
): string {
    const safe = Math.max(0, Math.round(seconds));

    if (style === 'full') {
        return `${formatUnit('hour', Math.floor(safe / 3600), locale)} ${formatUnit('minute', Math.floor((safe % 3600) / 60), locale, 2)}`;
    }

    if (safe === 0) {
        return formatUnit('minute', 0, locale);
    }

    if (safe < 60) {
        return `<${formatUnit('minute', 1, locale)}`;
    }

    const hours = Math.floor(safe / 3600);
    const minutes = Math.floor((safe % 3600) / 60);

    if (hours === 0) {
        return formatUnit('minute', minutes, locale);
    }

    if (style === 'compact' && minutes === 0) {
        return formatUnit('hour', hours, locale);
    }

    return `${formatUnit('hour', hours, locale)} ${formatUnit('minute', minutes, locale, style === 'dashboard' ? 2 : 1)}`;
}

/** Formatters bound to the active language, so React Compiler tracks the locale. */
export function useFormat() {
    const { i18n } = useTranslation();
    const locale = localeTag(i18n.language);

    return useMemo(
        () => ({
            locale,
            date: (value: DateInput, options: Intl.DateTimeFormatOptions) =>
                formatDate(value, options, locale),
            number: (value: number, options?: Intl.NumberFormatOptions) =>
                formatNumber(value, locale, options),
            duration: (seconds: number, style: DurationStyle = 'dashboard') =>
                formatDuration(seconds, locale, style),
        }),
        [locale],
    );
}

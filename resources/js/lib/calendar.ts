import { DEFAULT_LOCALE_TAG, withPlainSpaces } from '@/lib/format';

/** First column of a month grid: 0 for Sunday, 1 for Monday. */
export type WeekStart = 0 | 1;

/** Three-letter weekday labels, Sunday first unless the week starts on Monday, in the given locale tag. */
export const weekdayLabels = (
    locale: string = DEFAULT_LOCALE_TAG,
    weekStart: WeekStart = 0,
): { day: number; label: string }[] =>
    Array.from({ length: 7 }, (_, column) => {
        const day = (column + weekStart) % 7;
        const name = new Intl.DateTimeFormat(locale, {
            weekday: 'short',
            timeZone: 'UTC',
        })
            .format(new Date(Date.UTC(2023, 0, 1 + day)))
            .replace('.', '');

        return {
            day,
            label: name.charAt(0).toUpperCase() + name.slice(1, 3),
        };
    });

const pad = (value: number): string => value.toString().padStart(2, '0');

export const monthOf = (date: string): string => date.slice(0, 7);

export const shiftMonth = (month: string, months: number): string => {
    const [year, index] = month.split('-').map(Number);
    const shifted = new Date(Date.UTC(year, index - 1 + months, 1));

    return `${shifted.getUTCFullYear()}-${pad(shifted.getUTCMonth() + 1)}`;
};

export const monthLabel = (
    month: string,
    locale: string = DEFAULT_LOCALE_TAG,
): string => {
    const [year, index] = month.split('-').map(Number);

    return new Intl.DateTimeFormat(locale, {
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(year, index - 1, 1)));
};

export const daysOf = (
    month: string,
    weekStart: WeekStart = 0,
): (string | null)[] => {
    const [year, index] = month.split('-').map(Number);
    const leading =
        (new Date(Date.UTC(year, index - 1, 1)).getUTCDay() + 7 - weekStart) %
        7;
    const total = new Date(Date.UTC(year, index, 0)).getUTCDate();

    return Array.from({ length: leading + total }, (_, cell) =>
        cell < leading ? null : `${month}-${pad(cell - leading + 1)}`,
    );
};

export const startOfWeek = (date: string): string => {
    const [year, month, day] = date.split('-').map(Number);
    const weekday = new Date(Date.UTC(year, month - 1, day)).getUTCDay();
    const shifted = new Date(
        Date.UTC(year, month - 1, day - ((weekday + 6) % 7)),
    );

    return shifted.toISOString().slice(0, 10);
};

export const startOfMonth = (date: string): string => `${monthOf(date)}-01`;

export const endOfMonth = (date: string): string => {
    const [year, month] = date.split('-').map(Number);

    return new Date(Date.UTC(year, month, 0)).toISOString().slice(0, 10);
};

export const formatDateRange = (
    rangeStart: string,
    rangeEnd: string,
    withYear = true,
    locale: string = DEFAULT_LOCALE_TAG,
): string => {
    const format = new Intl.DateTimeFormat(locale, {
        month: 'short',
        day: 'numeric',
        year: withYear ? 'numeric' : undefined,
        timeZone: 'UTC',
    });
    const start = new Date(`${rangeStart}T00:00:00Z`);
    const end = new Date(`${rangeEnd}T00:00:00Z`);

    const label =
        rangeStart === rangeEnd
            ? format.format(start)
            : format.formatRange(start, end);

    return withPlainSpaces(label);
};

export const eachDay = (rangeStart: string, rangeEnd: string): string[] => {
    const [year, month, day] = rangeStart.split('-').map(Number);
    const last = Date.parse(`${rangeEnd}T00:00:00Z`);
    const days: string[] = [];

    for (
        let cursor = Date.UTC(year, month - 1, day);
        cursor <= last;
        cursor += 86_400_000
    ) {
        days.push(new Date(cursor).toISOString().slice(0, 10));
    }

    return days;
};

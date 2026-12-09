import { useTranslation } from 'react-i18next';
import { useFormat } from '@/lib/format';

type Period = {
    readonly date: string;
    readonly endDate: string;
    readonly dayCount: number;
    readonly partOfDay: boolean;
};

const dayOf = (date: string): Date => new Date(`${date}T00:00:00Z`);

/** How the Time off pages name a request: its days, its length and its hours. */
export function useTimeOffLabels() {
    const { t } = useTranslation();
    const { locale, duration } = useFormat();

    const hours = (seconds: number): string => duration(seconds, 'compact');

    const period = (row: Pick<Period, 'date' | 'endDate'>): string => {
        const thisYear = new Date().getUTCFullYear();
        const showYear =
            Number(row.date.slice(0, 4)) !== thisYear ||
            Number(row.endDate.slice(0, 4)) !== thisYear;
        const format = new Intl.DateTimeFormat(locale, {
            weekday: 'short',
            day: 'numeric',
            month: 'short',
            year: showYear ? 'numeric' : undefined,
            timeZone: 'UTC',
        });

        return row.date === row.endDate
            ? format.format(dayOf(row.date))
            : format.formatRange(dayOf(row.date), dayOf(row.endDate));
    };

    const length = (row: Period): string => {
        if (row.dayCount === 1) {
            return row.partOfDay ? t('Part of day') : t('Full day');
        }

        return t('{{count}} full days', { count: row.dayCount });
    };

    return { hours, period, length };
}

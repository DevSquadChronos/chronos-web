import { formatDateRange } from '@/lib/calendar';
import { formatDayLabel } from '@/lib/time-entries';

type Period = {
    readonly date: string;
    readonly endDate: string;
    readonly dayCount: number;
};

export const formatPeriodLabel = (period: Period, timezone: string): string =>
    period.date === period.endDate
        ? formatDayLabel(period.date, timezone)
        : formatDateRange(period.date, period.endDate);

export const formatDayCount = (dayCount: number): string =>
    `${dayCount} ${dayCount === 1 ? 'day' : 'days'}`;

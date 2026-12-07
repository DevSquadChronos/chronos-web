import { formatDashboardDuration } from '@/lib/dashboard';
import { formatNumber } from '@/lib/format';

const TEN_HOURS = 10 * 3600;

export function formatHours(seconds: number, locale: string): string {
    return seconds < TEN_HOURS
        ? formatDashboardDuration(seconds, locale)
        : `${formatNumber(Math.round(seconds / 3600), locale)}h`;
}

export function formatPercentValue(percent: number): string {
    return `${Math.round(percent)}%`;
}

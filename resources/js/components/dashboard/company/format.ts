import { formatDashboardDuration } from '@/lib/dashboard';

const TEN_HOURS = 10 * 3600;

export function formatHours(seconds: number): string {
    return seconds < TEN_HOURS
        ? formatDashboardDuration(seconds)
        : `${Math.round(seconds / 3600).toLocaleString('en-US')}h`;
}

export function formatPercentValue(percent: number): string {
    return `${Math.round(percent)}%`;
}

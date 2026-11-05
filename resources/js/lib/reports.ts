import { formatDashboardDuration } from '@/lib/dashboard';

export function formatPending(seconds: number): string {
    return `${formatDashboardDuration(seconds)} pending`;
}

export function formatWholeHours(seconds: number): string {
    return `${Math.round(seconds / 3600)}h`;
}

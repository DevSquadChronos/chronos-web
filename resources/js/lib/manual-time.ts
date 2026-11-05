export const MANUAL_TIME_FRAME_CLASSES =
    'overflow-hidden rounded-2xl border border-border bg-card';

export function formatManualShare(share: number | null): string {
    return share === null ? '—' : `${share.toFixed(1)}%`;
}

export function formatSignedDuration(seconds: number): string {
    const sign = seconds < 0 ? '-' : '+';
    const absolute = Math.abs(Math.round(seconds));
    const hours = Math.floor(absolute / 3600);
    const minutes = Math.floor((absolute % 3600) / 60);

    return `${sign}${hours}h ${minutes}m`;
}

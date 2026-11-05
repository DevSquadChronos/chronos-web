export const MANUAL_TIME_FRAME_CLASSES =
    'overflow-hidden rounded-2xl border border-border bg-card';

export function formatManualShare(share: number | null): string {
    return share === null ? '—' : `${share.toFixed(1)}%`;
}

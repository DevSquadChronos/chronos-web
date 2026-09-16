import type { TimeByProjectSlice } from '@/types/dashboard';

const SLICE_COLORS = [
    'var(--chart-1)',
    'var(--chart-2)',
    'var(--chart-3)',
    'var(--chart-4)',
    'var(--chart-5)',
];

const OTHER_COLOR = 'var(--chart-6)';

export function colorForSlice(
    slice: TimeByProjectSlice,
    index: number,
): string {
    return slice.key === 'other'
        ? OTHER_COLOR
        : SLICE_COLORS[index % SLICE_COLORS.length];
}

export function formatHours(hours: number): string {
    return `${hours.toFixed(1)}h`;
}

export function sliceTooltipLabel(slice: TimeByProjectSlice): string {
    return `${slice.label} · ${formatHours(slice.hours)} · ${slice.percentage}%`;
}

export function truncateProjectLabel(label: string, maxLength = 15): string {
    return label.length > maxLength
        ? `${label.slice(0, maxLength - 1)}…`
        : label;
}

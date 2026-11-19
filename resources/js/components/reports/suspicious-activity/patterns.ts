import type { ChartConfig } from '@/components/ui/chart';
import type { SuspiciousActivityPattern } from '@/types/reports';

/**
 * One color per pattern. The series tokens flip with the theme; the danger and
 * amber 400 tiers are intentionally the same in both modes, readable on light
 * and dark surfaces, as the estimates chart does for its over-budget bars.
 */
export const PATTERN_CHART_CONFIG = {
    external_device: {
        label: 'External device connected',
        color: 'var(--series-1)',
    },
    suspicious_command: {
        label: 'Suspicious command executed',
        color: 'var(--color-danger-400)',
    },
    artificial_activity: {
        label: 'Artificial activity',
        color: 'var(--color-amber-400)',
    },
    git_remote_changed: {
        label: 'Git remote changed',
        color: 'var(--series-2)',
    },
} satisfies ChartConfig & Record<SuspiciousActivityPattern, unknown>;

export const SUSPICIOUS_ACTIVITY_FRAME_CLASSES =
    'overflow-hidden rounded-2xl border border-border bg-card';

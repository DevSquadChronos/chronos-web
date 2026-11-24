import type { SuspiciousActivityPattern } from '@/types/reports';

/** Every pattern the report can show, in the order the server sends them. */
export const SUSPICIOUS_ACTIVITY_PATTERNS: readonly SuspiciousActivityPattern[] =
    [
        'external_device',
        'suspicious_command',
        'artificial_activity',
        'git_remote_changed',
    ];

export const PATTERN_LABEL_KEYS: Readonly<
    Record<SuspiciousActivityPattern, string>
> = {
    external_device: 'reports.suspicious.patterns.externalDevice.label',
    suspicious_command: 'reports.suspicious.patterns.suspiciousCommand.label',
    artificial_activity: 'reports.suspicious.patterns.artificialActivity.label',
    git_remote_changed: 'reports.suspicious.patterns.gitRemoteChanged.label',
};

export const PATTERN_DESCRIPTION_KEYS: Readonly<
    Record<SuspiciousActivityPattern, string>
> = {
    external_device:
        'reports.suspicious.patterns.externalDevice.description',
    suspicious_command:
        'reports.suspicious.patterns.suspiciousCommand.description',
    artificial_activity:
        'reports.suspicious.patterns.artificialActivity.description',
    git_remote_changed:
        'reports.suspicious.patterns.gitRemoteChanged.description',
};

/**
 * One color per pattern. The series tokens flip with the theme; the danger and
 * amber 400 tiers are intentionally the same in both modes, readable on light
 * and dark surfaces, as the estimates chart does for its over-budget bars.
 */
export const PATTERN_COLORS: Readonly<Record<SuspiciousActivityPattern, string>> =
    {
        external_device: 'var(--series-1)',
        suspicious_command: 'var(--color-danger-400)',
        artificial_activity: 'var(--color-amber-400)',
        git_remote_changed: 'var(--series-2)',
    };

export const SUSPICIOUS_ACTIVITY_FRAME_CLASSES =
    'overflow-hidden rounded-2xl border border-border bg-card';

import { DEFAULT_LOCALE_TAG, formatNumber } from '@/lib/format';

export const TODAY_TAB = 'today';

/** Translation keys for the report tabs, matched by the tab value the server sends. */
export const REPORT_TAB_LABEL_KEYS: Readonly<Partial<Record<string, string>>> =
    {
        overview: 'Overview',
        today: 'Today',
        'activity-baseline': 'Activity baseline',
        'apps-meetings': 'Apps & meetings',
        'manual-time': 'Manual time',
        estimates: 'Estimates',
        'suspicious-activity': 'Suspicious activity',
    };

export function formatWholeHours(
    seconds: number,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    return `${formatNumber(Math.round(seconds / 3600), locale)}h`;
}

/** Percentage for a value already expressed in percent, e.g. 62 gives "62%" (or "62 %" in Spanish). */
export function formatPercentage(
    percent: number,
    locale: string = DEFAULT_LOCALE_TAG,
): string {
    return formatNumber(percent / 100, locale, {
        style: 'percent',
        maximumFractionDigits: 1,
    });
}

export const METRIC_HINTS = {
    activity: {
        label: 'How activity and idle time are measured',
        text: 'Activity is measured every minute of tracked time from keyboard and mouse use; each minute counts whichever is higher. Idle is the share of tracked time without input. Minutes in a detected meeting are never counted as idle.',
    },
    meeting: {
        label: 'How meeting time is measured',
        text: 'Tracked minutes in which the desktop app detected a meeting in Zoom, Microsoft Teams, Google Meet, a Slack huddle, Discord or another call app. Meeting time is part of tracked time and is not counted as idle.',
    },
    manual: {
        label: 'How manual time is measured',
        text: 'Time from entries that were added or edited by hand instead of recorded by the running timer, as a share of tracked time.',
    },
    offExpected: {
        label: 'How off expected hours is measured',
        text: 'People whose tracked time is more than 8% below or above expected for the period. Expected time is 8 hours per workday, not counting PTO days.',
    },
    suspicious: {
        label: 'What counts as a suspicious event',
        text: 'Events flagged by the desktop app: an external device connected, a suspicious command executed, artificial activity, or a git remote changed.',
    },
    screencasts: {
        label: 'What screencasts capture',
        text: 'Screenshots are taken only while the timer is running, at the interval your organization set (every 5, 10 or 15 minutes). Each connected display is captured. Your organization can blur screenshots or turn capture off.',
    },
} as const;

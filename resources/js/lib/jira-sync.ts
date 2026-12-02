const MINUTE_SECONDS = 60;
const HOUR_SECONDS = 3600;
const DAY_SECONDS = 86400;

const relativeTime = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });

/**
 * "12 minutes ago" style label for the last Jira sync. Anything under a minute reads "just now".
 */
export function formatJiraSyncedAgo(
    lastSyncedAt: string,
    now: Date = new Date(),
): string {
    const elapsedSeconds = Math.max(
        0,
        Math.round((now.getTime() - new Date(lastSyncedAt).getTime()) / 1000),
    );

    if (elapsedSeconds < MINUTE_SECONDS) {
        return 'just now';
    }

    if (elapsedSeconds < HOUR_SECONDS) {
        return relativeTime.format(
            -Math.floor(elapsedSeconds / MINUTE_SECONDS),
            'minute',
        );
    }

    if (elapsedSeconds < DAY_SECONDS) {
        return relativeTime.format(
            -Math.floor(elapsedSeconds / HOUR_SECONDS),
            'hour',
        );
    }

    return relativeTime.format(
        -Math.floor(elapsedSeconds / DAY_SECONDS),
        'day',
    );
}

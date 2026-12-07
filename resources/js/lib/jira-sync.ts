const MINUTE_SECONDS = 60;
const HOUR_SECONDS = 3600;
const DAY_SECONDS = 86400;

/**
 * "12 minutes ago" style label for the last Jira sync in the given locale, or null when it was under a minute ago.
 */
export function formatJiraSyncedAgo(
    lastSyncedAt: string,
    locale: string,
    now: Date = new Date(),
): string | null {
    const relativeTime = new Intl.RelativeTimeFormat(locale, {
        numeric: 'auto',
    });
    const elapsedSeconds = Math.max(
        0,
        Math.round((now.getTime() - new Date(lastSyncedAt).getTime()) / 1000),
    );

    if (elapsedSeconds < MINUTE_SECONDS) {
        return null;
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

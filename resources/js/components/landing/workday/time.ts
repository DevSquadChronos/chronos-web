/** A fixed local date at the given minute of the day, for formatting clock labels with `useFormat().date`. */
export function workdayDate(minute: number): Date {
    const wrapped = ((Math.floor(minute) % 1440) + 1440) % 1440;

    return new Date(2026, 0, 6, Math.floor(wrapped / 60), wrapped % 60);
}

/** Options for an hour and minute clock label in the active locale. */
export const CLOCK_FORMAT: Intl.DateTimeFormatOptions = {
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
};

/** How far `minute` is between `from` and `to`, clamped to 0…1. */
export function progressBetween(
    minute: number,
    from: number,
    to: number,
): number {
    return Math.min(1, Math.max(0, (minute - from) / (to - from)));
}

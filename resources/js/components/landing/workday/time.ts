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

/** Tracked work intervals through the story, in minutes of the day. Feeds "tracked so far". */
export const WORK_INTERVALS: ReadonlyArray<readonly [number, number]> = [
    [522, 612],
    [615, 732],
    [752, 840],
    [845, 1020],
    [1030, 1105],
];

/** Minutes tracked up to `minute`. */
export function trackedMinutesAt(minute: number): number {
    return WORK_INTERVALS.reduce(
        (sum, [start, end]) => sum + Math.max(0, Math.min(minute, end) - start),
        0,
    );
}

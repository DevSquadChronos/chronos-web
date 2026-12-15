import { WORK_INTERVALS } from '@/components/landing/workday/time';

/** First and last minute shown on the hero timelines (08:00 to 20:00). */
export const TIMELINE_START_MINUTE = 480;
export const TIMELINE_END_MINUTE = 1200;

/** Axis ticks, in minutes of the day. */
export const TIMELINE_TICKS: readonly number[] = [480, 720, 960, 1200];

export type TimelineSegment = {
    readonly key: string;
    readonly left: number;
    readonly width: number;
};

/** Position of a minute on the timeline, as a percentage of its width. */
export function timelinePercent(minute: number): number {
    const span = TIMELINE_END_MINUTE - TIMELINE_START_MINUTE;

    return Number((((minute - TIMELINE_START_MINUTE) / span) * 100).toFixed(3));
}

/** The tracked work intervals as positioned bar segments. */
export const TIMELINE_SEGMENTS: readonly TimelineSegment[] = WORK_INTERVALS.map(
    ([start, end]) => ({
        key: `${start}-${end}`,
        left: timelinePercent(start),
        width: Number(
            (timelinePercent(end) - timelinePercent(start)).toFixed(3),
        ),
    }),
);

import { useMemo } from 'react';
import {
    SECONDS_IN_DAY,
    formatClock,
    secondsIntoDay,
} from '@/lib/time-entries';
import type { TimeEntryRow } from '@/types/time-entries';

type Props = {
    readonly entries: readonly TimeEntryRow[];
    readonly date: string;
    readonly timezone: string;
};

type Band = {
    readonly id: number;
    readonly left: number;
    readonly width: number;
    readonly label: string;
    readonly adjusted: boolean;
};

const HOUR_TICKS = [2, 4, 6, 8, 10, 12, 14, 16, 18, 20, 22];

export default function DayTimeline({ entries, date, timezone }: Props) {
    const bands = useMemo<Band[]>(
        () =>
            entries
                .filter((entry) => entry.endedAt !== null)
                .map((entry) => {
                    const from = secondsIntoDay(
                        entry.startedAt,
                        date,
                        timezone,
                    );
                    const to = secondsIntoDay(
                        entry.endedAt as string,
                        date,
                        timezone,
                    );

                    return {
                        id: entry.id,
                        left: (from / SECONDS_IN_DAY) * 100,
                        width: Math.max(
                            0.2,
                            ((to - from) / SECONDS_IN_DAY) * 100,
                        ),
                        label: `${formatClock(entry.startedAt, timezone)}–${formatClock(entry.endedAt, timezone)}`,
                        adjusted: entry.isManuallyAdjusted,
                    };
                }),
        [date, entries, timezone],
    );

    return (
        <div className="flex flex-col gap-1.5 px-0.5 pt-5 pb-6">
            <div className="relative h-18 w-full">
                <div className="absolute inset-x-0 top-3.5 h-11 rounded bg-slate-100 dark:bg-slate-800" />

                {Array.from({ length: 25 }, (_, hour) => hour).map((hour) => (
                    <div
                        key={`gridline-${hour}`}
                        className="absolute top-0 h-18 w-px bg-slate-200 dark:bg-slate-700"
                        style={{ left: `${(hour / 24) * 100}%` }}
                    />
                ))}

                {bands.map((band) => (
                    <div
                        key={band.id}
                        title={band.label}
                        className={
                            band.adjusted
                                ? 'absolute top-3.5 h-11 rounded-sm border border-white bg-amber-400 dark:border-slate-900 dark:bg-amber-500'
                                : 'absolute top-3.5 h-11 rounded-sm border border-white bg-emerald-400 dark:border-slate-900 dark:bg-emerald-500'
                        }
                        style={{
                            left: `${band.left}%`,
                            width: `${band.width}%`,
                        }}
                    />
                ))}
            </div>

            <div className="relative h-4 w-full">
                {HOUR_TICKS.map((hour) => (
                    <span
                        key={`tick-${hour}`}
                        className="absolute -translate-x-1/2 text-xs tracking-wide text-slate-500 dark:text-slate-400"
                        style={{ left: `${(hour / 24) * 100}%` }}
                    >
                        {hour}
                    </span>
                ))}
            </div>

            <div className="flex flex-wrap items-center gap-5 pt-1">
                <Swatch
                    className="bg-emerald-400 dark:bg-emerald-500"
                    label="Worked"
                />
                <Swatch
                    className="bg-amber-400 dark:bg-amber-500"
                    label="Manually adjusted"
                />
                <Swatch
                    className="bg-slate-200 dark:bg-slate-700"
                    label="Not working"
                />
            </div>
        </div>
    );
}

function Swatch({
    className,
    label,
}: {
    readonly className: string;
    readonly label: string;
}) {
    return (
        <span className="flex items-center gap-1.5 text-xs tracking-wide text-slate-600 dark:text-slate-300">
            <span className={`size-2.5 rounded-xs ${className}`} />
            {label}
        </span>
    );
}

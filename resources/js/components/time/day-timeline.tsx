import { useMemo } from 'react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import {
    SECONDS_IN_DAY,
    clockToInstant,
    formatClock,
    secondsIntoDay,
    shiftDate,
} from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type { TimelineBand } from '@/types/time-entries';

type Props = {
    readonly entries: readonly TimelineBand[];
    readonly date: string;
    readonly timezone: string;
    readonly showLegend?: boolean;
};

type Band = {
    readonly id: number;
    readonly left: number;
    readonly width: number;
    readonly label: string;
    readonly adjusted: boolean;
};

type Gap = {
    readonly key: string;
    readonly left: number;
    readonly width: number;
    readonly label: string;
};

const HOUR_TICKS = [2, 4, 6, 8, 10, 12, 14, 16, 18, 20, 22];

const TRIGGER_FOCUS_CLASSES =
    'focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:focus-visible:ring-indigo-400';

function notWorkingGaps(
    entries: readonly TimelineBand[],
    date: string,
    timezone: string,
): Gap[] {
    if (entries.length === 0) {
        return [];
    }

    const nextDay = clockToInstant('00:00', shiftDate(date, 1), timezone);
    const now = new Date().toISOString();
    const closesAt =
        nextDay !== null && Date.parse(nextDay) < Date.parse(now)
            ? nextDay
            : now;

    const gaps: Gap[] = [];
    const addGap = (from: string, to: string) => {
        const start = secondsIntoDay(from, date, timezone);
        const end = secondsIntoDay(to, date, timezone);

        if (end <= start) {
            return;
        }

        gaps.push({
            key: from,
            left: (start / SECONDS_IN_DAY) * 100,
            width: ((end - start) / SECONDS_IN_DAY) * 100,
            label: `${formatClock(from, timezone)}–${formatClock(to, timezone)} · Not working`,
        });
    };

    let cursor =
        clockToInstant('00:00', date, timezone) ?? entries[0].startedAt;

    for (const entry of [...entries].sort(
        (a, b) => Date.parse(a.startedAt) - Date.parse(b.startedAt),
    )) {
        if (Date.parse(entry.startedAt) > Date.parse(cursor)) {
            addGap(cursor, entry.startedAt);
        }

        const endedAt = entry.endedAt ?? closesAt;

        if (Date.parse(endedAt) > Date.parse(cursor)) {
            cursor = endedAt;
        }
    }

    if (Date.parse(closesAt) > Date.parse(cursor)) {
        addGap(cursor, closesAt);
    }

    return gaps;
}

export default function DayTimeline({
    entries,
    date,
    timezone,
    showLegend = true,
}: Props) {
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
                        label: `${formatClock(entry.startedAt, timezone)}–${formatClock(entry.endedAt, timezone)}${entry.label === undefined ? '' : ` · ${entry.label}`}`,
                        adjusted: entry.isManuallyAdjusted,
                    };
                }),
        [date, entries, timezone],
    );

    const gaps = useMemo(
        () => notWorkingGaps(entries, date, timezone),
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

                {gaps.map((gap) => (
                    <Tooltip key={gap.key}>
                        <TooltipTrigger asChild>
                            <button
                                type="button"
                                aria-label={gap.label}
                                className={cn(
                                    'absolute top-3.5 h-11 cursor-default rounded-sm transition-colors hover:bg-slate-200/70 dark:hover:bg-slate-700/60',
                                    TRIGGER_FOCUS_CLASSES,
                                )}
                                style={{
                                    left: `${gap.left}%`,
                                    width: `${gap.width}%`,
                                }}
                            />
                        </TooltipTrigger>
                        <TooltipContent>{gap.label}</TooltipContent>
                    </Tooltip>
                ))}

                {bands.map((band) => (
                    <Tooltip key={band.id}>
                        <TooltipTrigger asChild>
                            <button
                                type="button"
                                aria-label={band.label}
                                className={cn(
                                    'absolute top-3.5 h-11 cursor-default rounded-sm border border-white dark:border-slate-900',
                                    TRIGGER_FOCUS_CLASSES,
                                    band.adjusted
                                        ? 'bg-amber-400 dark:bg-amber-500'
                                        : 'bg-emerald-400 dark:bg-emerald-500',
                                )}
                                style={{
                                    left: `${band.left}%`,
                                    width: `${band.width}%`,
                                }}
                            />
                        </TooltipTrigger>
                        <TooltipContent>{band.label}</TooltipContent>
                    </Tooltip>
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

            {showLegend ? (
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
            ) : null}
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

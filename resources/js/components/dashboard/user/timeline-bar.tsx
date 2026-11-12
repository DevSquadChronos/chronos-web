import { useMemo, useState } from 'react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { formatDashboardDuration } from '@/lib/dashboard';
import { formatTime, secondsIntoDay } from '@/lib/time-entries';
import type { TimeFormat } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type { UserDashboardTimelineDay } from '@/types/user-dashboard';

const HOUR = 3600;
const MAX_HOURLY_TICKS = 13;
const EMPTY_DAY_FROM = 8 * HOUR;
const EMPTY_DAY_TO = 18 * HOUR;
const DAY = 24 * HOUR;

const KIND_FILLS = {
    worked: 'bg-timeline-worked',
    adjusted: 'bg-timeline-adjusted',
} as const;

type Kind = keyof typeof KIND_FILLS;

type Segment = {
    readonly id: number;
    readonly label: string;
    readonly kind: Kind;
    readonly from: number;
    readonly to: number;
    readonly clockRange: string;
    readonly duration: string;
};

type CarriedOver = {
    readonly endedAt: string;
    readonly label: string;
    readonly previousDate: string;
};

type Props = {
    readonly day: Readonly<UserDashboardTimelineDay>;
    readonly timezone: string;
    readonly timeFormat?: TimeFormat;
    readonly fullDay?: boolean;
    readonly carriedOver?: CarriedOver | null;
};

function hourLabel(seconds: number, timeFormat: TimeFormat): string {
    const hour = Math.floor(seconds / HOUR);

    if (timeFormat === '24h') {
        return `${String(hour).padStart(2, '0')}:00`;
    }

    return `${hour % 12 || 12} ${hour % 24 < 12 ? 'AM' : 'PM'}`;
}

export default function TimelineBar({
    day,
    timezone,
    timeFormat = '24h',
    fullDay = false,
    carriedOver = null,
}: Props) {
    const [hovered, setHovered] = useState<number | null>(null);

    const carriedTo =
        carriedOver === null
            ? null
            : secondsIntoDay(carriedOver.endedAt, day.date, timezone);

    const segments = useMemo<Segment[]>(
        () =>
            day.bands
                .filter((band) => band.endedAt !== null)
                .map((band) => {
                    const endedAt = band.endedAt as string;

                    return {
                        id: band.id,
                        label: band.label,
                        kind: band.isManuallyAdjusted ? 'adjusted' : 'worked',
                        from: secondsIntoDay(
                            band.startedAt,
                            day.date,
                            timezone,
                        ),
                        to: secondsIntoDay(endedAt, day.date, timezone),
                        clockRange: `${formatTime(band.startedAt, timezone, timeFormat)} – ${formatTime(endedAt, timezone, timeFormat)}`,
                        duration: formatDashboardDuration(
                            (Date.parse(endedAt) - Date.parse(band.startedAt)) /
                                1000,
                        ),
                    };
                }),
        [day, timeFormat, timezone],
    );

    const hasSegments = segments.length > 0;
    const first = hasSegments
        ? Math.min(...segments.map((segment) => segment.from))
        : EMPTY_DAY_FROM;
    const last = hasSegments
        ? Math.max(...segments.map((segment) => segment.to))
        : EMPTY_DAY_TO;
    const rangeStart = fullDay ? 0 : Math.floor(first / HOUR) * HOUR;
    const rangeEnd = fullDay
        ? DAY
        : Math.max(rangeStart + HOUR, Math.ceil(last / HOUR) * HOUR);
    const span = rangeEnd - rangeStart;
    const percent = (seconds: number) => ((seconds - rangeStart) / span) * 100;

    const hours = Array.from(
        { length: span / HOUR + 1 },
        (_, index) => rangeStart + index * HOUR,
    );
    const tickStep = hours.length > MAX_HOURLY_TICKS ? 2 : 1;
    const ticks = hours.filter((_, index) => index % tickStep === 0);
    const kinds = (Object.keys(KIND_FILLS) as Kind[]).filter((kind) =>
        segments.some((segment) => segment.kind === kind),
    );

    const worked = {
        label: 'Worked',
        value: formatDashboardDuration(day.trackedSeconds),
    };

    const summary =
        day.startedAt === null
            ? [worked]
            : [
                  worked,
                  {
                      label: 'Started',
                      value: formatTime(day.startedAt, timezone, timeFormat),
                  },
                  {
                      label: 'Finished',
                      value: formatTime(day.finishedAt, timezone, timeFormat),
                  },
              ];

    return (
        <div className="flex min-w-0 flex-col gap-4">
            <div className="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-2">
                <dl className="flex flex-wrap items-baseline gap-x-6 gap-y-1">
                    {summary.map((item) => (
                        <div
                            key={item.label}
                            className="inline-flex items-baseline gap-2"
                        >
                            <dt className="text-lg font-medium text-muted-foreground">
                                {item.label}
                            </dt>
                            <dd className="text-lg font-extrabold tracking-[-0.02em] text-foreground tabular-nums">
                                {item.value}
                            </dd>
                        </div>
                    ))}
                </dl>

                <ul className="flex gap-4">
                    {kinds.map((kind) => (
                        <li
                            key={kind}
                            className="inline-flex items-center gap-1.5 text-[13px]/[18px] font-medium text-muted-foreground"
                        >
                            <span
                                aria-hidden="true"
                                className={cn(
                                    'size-2.5 rounded-[3px]',
                                    KIND_FILLS[kind],
                                )}
                            />
                            {kind === 'worked' ? 'Worked' : 'Manual time'}
                        </li>
                    ))}
                </ul>
            </div>

            <div className="flex flex-col gap-1.5 pt-0.5">
                <div
                    role="group"
                    aria-label="Day timeline"
                    className="relative h-7 rounded-lg bg-muted"
                >
                    {hours.slice(1, -1).map((hour) => (
                        <span
                            key={hour}
                            aria-hidden="true"
                            className="absolute inset-y-0 w-px bg-divider"
                            style={{ left: `${percent(hour)}%` }}
                        />
                    ))}

                    {carriedOver !== null && carriedTo !== null && (
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <button
                                    type="button"
                                    aria-label={`${carriedOver.label} · continues from the previous day until ${formatTime(carriedOver.endedAt, timezone, timeFormat)}`}
                                    className="absolute inset-y-0 origin-left cursor-default rounded-[6px] bg-timeline-worked/35 [background-image:repeating-linear-gradient(135deg,transparent,transparent_5px,var(--color-card)_5px,var(--color-card)_6px)] ring-1 ring-card ring-inset focus-visible:z-10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    style={{
                                        left: `${percent(0)}%`,
                                        width: `${Math.max(0.4, percent(carriedTo) - percent(0))}%`,
                                    }}
                                />
                            </TooltipTrigger>
                            <TooltipContent>
                                {carriedOver.label} · continues from the
                                previous day ·{' '}
                                <span className="font-mono">
                                    {formatTime(
                                        carriedOver.endedAt,
                                        timezone,
                                        timeFormat,
                                    )}
                                </span>
                            </TooltipContent>
                        </Tooltip>
                    )}

                    {segments.map((segment, index) => {
                        const tooltip = `${segment.label} · ${segment.clockRange} · ${segment.duration}${segment.kind === 'adjusted' ? ' · manual time' : ''}`;

                        return (
                            <Tooltip key={segment.id}>
                                <TooltipTrigger asChild>
                                    <button
                                        type="button"
                                        aria-label={tooltip}
                                        onMouseEnter={() =>
                                            setHovered(segment.id)
                                        }
                                        onMouseLeave={() => setHovered(null)}
                                        onFocus={() => setHovered(segment.id)}
                                        onBlur={() => setHovered(null)}
                                        className={cn(
                                            'absolute inset-y-0 origin-left animate-grow cursor-default rounded-[6px] ring-1 ring-card transition-opacity ring-inset focus-visible:z-10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:animate-none',
                                            KIND_FILLS[segment.kind],
                                            hovered !== null &&
                                                hovered !== segment.id &&
                                                'opacity-55',
                                        )}
                                        style={{
                                            left: `${percent(segment.from)}%`,
                                            width: `${Math.max(0.4, percent(segment.to) - percent(segment.from))}%`,
                                            animationDelay: `${index * 30}ms`,
                                        }}
                                    />
                                </TooltipTrigger>
                                <TooltipContent>
                                    {segment.label} ·{' '}
                                    <span className="font-mono">
                                        {segment.clockRange}
                                    </span>{' '}
                                    · {segment.duration}
                                    {segment.kind === 'adjusted'
                                        ? ' · manual time'
                                        : ''}
                                </TooltipContent>
                            </Tooltip>
                        );
                    })}
                </div>

                <div aria-hidden="true" className="relative h-[18px]">
                    {ticks.map((hour) => (
                        <span
                            key={hour}
                            className={cn(
                                'absolute font-mono text-xs/[18px] font-medium whitespace-nowrap text-muted-foreground',
                                hour === rangeStart && 'translate-x-0',
                                hour === rangeEnd && '-translate-x-full',
                                hour !== rangeStart &&
                                    hour !== rangeEnd &&
                                    '-translate-x-1/2',
                            )}
                            style={{ left: `${percent(hour)}%` }}
                        >
                            {hourLabel(hour, timeFormat)}
                        </span>
                    ))}
                </div>
            </div>
        </div>
    );
}

import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useFormat } from '@/lib/format';
import { secondsIntoDay } from '@/lib/time-entries';
import type { TimeFormat } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type { UserDashboardTimelineDay } from '@/types/user-dashboard';

const HOUR = 3600;
const MAX_HOURLY_TICKS = 13;
const EMPTY_DAY_FROM = 8 * HOUR;
const EMPTY_DAY_TO = 18 * HOUR;
const DAY = 24 * HOUR;
const MIN_SEGMENT_SECONDS = 60;

const KIND_FILLS = {
    worked: 'bg-timeline-worked',
    adjusted: 'bg-timeline-adjusted',
    pto: 'bg-timeline-pto',
} as const;

const BLEND_FILLS = {
    worked: 'bg-[color-mix(in_oklab,var(--timeline-pto)_50%,var(--timeline-worked))]',
    adjusted:
        'bg-[color-mix(in_oklab,var(--timeline-pto)_50%,var(--timeline-adjusted))]',
} as const;

export type Kind = keyof typeof KIND_FILLS;

const KIND_LABEL_KEYS: Record<Kind, string> = {
    worked: 'Worked',
    adjusted: 'Manual time',
    pto: 'PTO',
};

type Segment = {
    readonly id: number;
    readonly label: string;
    readonly kind: Kind;
    readonly from: number;
    readonly to: number;
    readonly clockRange: string;
    readonly duration: string;
};

type Piece = {
    readonly kind: Kind;
    readonly startedAt: string;
    readonly endedAt: string;
};

type SummaryItem = {
    readonly label: string;
    readonly value: string;
};

type CarriedOver = {
    readonly id?: number;
    readonly isPto?: boolean;
    readonly endedAt: string;
    readonly label: string;
    readonly previousDate: string;
};

type Props = {
    readonly day: Readonly<UserDashboardTimelineDay>;
    readonly timezone: string;
    readonly timeFormat?: TimeFormat;
    readonly fullDay?: boolean;
    readonly range?: { readonly from: number; readonly to: number };
    readonly tickEveryHours?: number;
    readonly summary?: readonly SummaryItem[];
    readonly showLegend?: boolean;
    readonly compact?: boolean;
    readonly carriedOver?: CarriedOver | null;
    readonly onSegmentHover?: (id: number | null) => void;
    readonly onSegmentSelect?: (id: number) => void;
};

export function TimelineLegend({
    kinds,
}: Readonly<{ kinds: readonly Kind[] }>) {
    const { t } = useTranslation();

    return (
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
                    {t(KIND_LABEL_KEYS[kind])}
                </li>
            ))}
        </ul>
    );
}

function clockLabel(
    instant: string | null,
    timezone: string,
    timeFormat: TimeFormat,
    locale: string,
): string {
    if (instant === null) {
        return '—';
    }

    return new Intl.DateTimeFormat(locale, {
        hour: timeFormat === '24h' ? '2-digit' : 'numeric',
        minute: '2-digit',
        hourCycle: timeFormat === '24h' ? 'h23' : 'h12',
        timeZone: timezone,
    }).format(new Date(instant));
}

function bandPieces(
    band: Readonly<UserDashboardTimelineDay['bands'][number]>,
    endedAt: string,
): Piece[] {
    if (band.isPto) {
        return [{ kind: 'pto', startedAt: band.startedAt, endedAt }];
    }

    const end = Date.parse(endedAt);
    const piece = (kind: Kind, from: number, to: number): Piece => ({
        kind,
        startedAt: new Date(from).toISOString(),
        endedAt: new Date(to).toISOString(),
    });
    const pieces: Piece[] = [];
    let cursor = Date.parse(band.startedAt);

    for (const span of band.manualSpans) {
        const from = Math.max(cursor, Date.parse(span.startedAt));
        const to = Math.min(end, Date.parse(span.endedAt));

        if (to - from < MIN_SEGMENT_SECONDS * 1000) {
            continue;
        }

        if (from > cursor) {
            pieces.push(piece('worked', cursor, from));
        }

        pieces.push(piece('adjusted', from, to));
        cursor = to;
    }

    if (end > cursor) {
        pieces.push(piece('worked', cursor, end));
    }

    return pieces;
}

function hourLabel(
    seconds: number,
    timeFormat: TimeFormat,
    locale: string,
): string {
    if (timeFormat === '24h') {
        return `${String(Math.floor(seconds / HOUR)).padStart(2, '0')}:00`;
    }

    return new Intl.DateTimeFormat(locale, {
        hour: 'numeric',
        hourCycle: 'h12',
        timeZone: 'UTC',
    }).format(new Date(seconds * 1000));
}

export default function TimelineBar({
    day,
    timezone,
    timeFormat = '24h',
    fullDay = false,
    range,
    tickEveryHours,
    summary: summaryOverride,
    showLegend = true,
    compact = false,
    carriedOver = null,
    onSegmentHover,
    onSegmentSelect,
}: Props) {
    const { t } = useTranslation();
    const { duration, locale } = useFormat();
    const [hovered, setHovered] = useState<number | null>(null);

    const hoverSegment = (id: number | null) => {
        setHovered(id);
        onSegmentHover?.(id);
    };

    const carriedTo =
        carriedOver === null
            ? null
            : secondsIntoDay(carriedOver.endedAt, day.date, timezone);

    const carriedPto = carriedOver?.isPto === true ? carriedOver : null;

    const segments = useMemo<Segment[]>(() => {
        const built: Segment[] = day.bands
            .filter(
                (band) =>
                    band.endedAt !== null &&
                    (Date.parse(band.endedAt) - Date.parse(band.startedAt)) /
                        1000 >=
                        MIN_SEGMENT_SECONDS,
            )
            .flatMap((band) =>
                bandPieces(band, band.endedAt as string).map(
                    (piece) =>
                        ({
                            id: band.id,
                            label: band.label,
                            kind: piece.kind,
                            from: secondsIntoDay(
                                piece.startedAt,
                                day.date,
                                timezone,
                            ),
                            to: secondsIntoDay(
                                piece.endedAt,
                                day.date,
                                timezone,
                            ),
                            clockRange: `${clockLabel(piece.startedAt, timezone, timeFormat, locale)} – ${clockLabel(piece.endedAt, timezone, timeFormat, locale)}`,
                            duration: duration(
                                (Date.parse(piece.endedAt) -
                                    Date.parse(piece.startedAt)) /
                                    1000,
                            ),
                        }) satisfies Segment,
                ),
            );

        if (carriedPto !== null && carriedTo !== null && carriedTo > 0) {
            const startsAt = new Date(
                Date.parse(carriedPto.endedAt) - carriedTo * 1000,
            ).toISOString();

            built.push({
                id: carriedPto.id ?? -1,
                label: carriedPto.label,
                kind: 'pto',
                from: 0,
                to: carriedTo,
                clockRange: `${clockLabel(startsAt, timezone, timeFormat, locale)} – ${clockLabel(carriedPto.endedAt, timezone, timeFormat, locale)}`,
                duration: duration(carriedTo),
            });
        }

        // PTO is painted first so tracked time sits on top of it, solid.
        return built.sort(
            (a, b) => Number(b.kind === 'pto') - Number(a.kind === 'pto'),
        );
    }, [carriedPto, carriedTo, day, duration, locale, timeFormat, timezone]);

    const blends = useMemo(
        () =>
            segments
                .filter((segment) => segment.kind !== 'pto')
                .flatMap((segment) =>
                    segments
                        .filter((other) => other.kind === 'pto')
                        .map((pto) => ({
                            id: `${pto.id}-${segment.id}-${segment.from}`,
                            kind: segment.kind as keyof typeof BLEND_FILLS,
                            from: Math.max(segment.from, pto.from),
                            to: Math.min(segment.to, pto.to),
                        }))
                        .filter((blend) => blend.to > blend.from),
                ),
        [segments],
    );

    const hasSegments = segments.length > 0;
    const first = hasSegments
        ? Math.min(...segments.map((segment) => segment.from))
        : EMPTY_DAY_FROM;
    const last = hasSegments
        ? Math.max(...segments.map((segment) => segment.to))
        : EMPTY_DAY_TO;
    const rangeStart =
        range?.from ?? (fullDay ? 0 : Math.floor(first / HOUR) * HOUR);
    const rangeEnd =
        range?.to ??
        (fullDay
            ? DAY
            : Math.max(rangeStart + HOUR, Math.ceil(last / HOUR) * HOUR));
    const span = rangeEnd - rangeStart;
    const percent = (seconds: number) => ((seconds - rangeStart) / span) * 100;

    const hours = Array.from(
        { length: span / HOUR + 1 },
        (_, index) => rangeStart + index * HOUR,
    );
    const tickStep =
        tickEveryHours ?? (hours.length > MAX_HOURLY_TICKS ? 2 : 1);
    const ticks = hours.filter((_, index) => index % tickStep === 0);
    const kinds = (Object.keys(KIND_FILLS) as Kind[]).filter((kind) =>
        segments.some((segment) => segment.kind === kind),
    );

    const worked = {
        label: t('Worked'),
        value: duration(day.trackedSeconds),
    };

    const summary: readonly SummaryItem[] =
        summaryOverride ??
        (day.startedAt === null
            ? [worked]
            : [
                  worked,
                  {
                      label: t('Started'),
                      value: clockLabel(
                          day.startedAt,
                          timezone,
                          timeFormat,
                          locale,
                      ),
                  },
                  {
                      label: t('Finished'),
                      value: clockLabel(
                          day.finishedAt,
                          timezone,
                          timeFormat,
                          locale,
                      ),
                  },
              ]);
    const legendKinds = showLegend ? kinds : [];
    const hasHeader = summary.length > 0 || legendKinds.length > 0;

    return (
        <div
            className={cn('flex min-w-0 flex-col', compact ? 'gap-2' : 'gap-4')}
        >
            {hasHeader ? (
                <div className="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-2">
                    <dl
                        className={cn(
                            'items-baseline gap-y-1',
                            compact
                                ? 'grid grid-cols-2 gap-x-4 @min-[480px]:flex @min-[480px]:flex-wrap @min-[480px]:gap-x-6'
                                : 'flex flex-wrap gap-x-6',
                        )}
                    >
                        {summary.map((item) => (
                            <div
                                key={item.label}
                                className={cn(
                                    'items-baseline gap-2',
                                    compact
                                        ? 'flex flex-col gap-0 @min-[480px]:inline-flex @min-[480px]:flex-row @min-[480px]:gap-2'
                                        : 'inline-flex',
                                )}
                            >
                                <dt
                                    className={cn(
                                        'font-medium text-muted-foreground',
                                        compact ? 'text-sm' : 'text-lg',
                                    )}
                                >
                                    {item.label}
                                </dt>
                                <dd
                                    className={cn(
                                        'font-extrabold tracking-[-0.02em] text-foreground tabular-nums',
                                        compact ? 'text-sm' : 'text-lg',
                                    )}
                                >
                                    {item.value}
                                </dd>
                            </div>
                        ))}
                    </dl>

                    <TimelineLegend kinds={legendKinds} />
                </div>
            ) : null}

            <div className="flex flex-col gap-1.5 pt-0.5">
                <fieldset
                    aria-label={t('Day timeline')}
                    className={cn(
                        'relative shrink-0 rounded-lg bg-muted',
                        compact ? 'h-5' : 'h-7',
                    )}
                >
                    {hours.slice(1, -1).map((hour) => (
                        <span
                            key={hour}
                            aria-hidden="true"
                            className="absolute inset-y-0 w-px bg-divider"
                            style={{ left: `${percent(hour)}%` }}
                        />
                    ))}

                    {carriedOver !== null &&
                        carriedPto === null &&
                        carriedTo !== null && (
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <button
                                        type="button"
                                        aria-label={t(
                                            '{{label}} · continues from the previous day until {{time}}',
                                            {
                                                label: carriedOver.label,
                                                time: clockLabel(
                                                    carriedOver.endedAt,
                                                    timezone,
                                                    timeFormat,
                                                    locale,
                                                ),
                                            },
                                        )}
                                        className="absolute inset-y-0 origin-left cursor-default rounded-[6px] bg-timeline-worked/35 [background-image:repeating-linear-gradient(135deg,transparent,transparent_5px,var(--color-card)_5px,var(--color-card)_6px)] ring-1 ring-card ring-inset focus-visible:z-10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        style={{
                                            left: `${percent(0)}%`,
                                            width: `${Math.max(0.4, percent(carriedTo) - percent(0))}%`,
                                        }}
                                    />
                                </TooltipTrigger>
                                <TooltipContent>
                                    {t(
                                        '{{label}} · continues from the previous day until {{time}}',
                                        {
                                            label: carriedOver.label,
                                            time: clockLabel(
                                                carriedOver.endedAt,
                                                timezone,
                                                timeFormat,
                                                locale,
                                            ),
                                        },
                                    )}
                                </TooltipContent>
                            </Tooltip>
                        )}

                    {segments.map((segment, index) => {
                        const tooltip =
                            segment.kind === 'adjusted'
                                ? t(
                                      '{{label}} · {{clock}} · {{duration}} · manual time',
                                      {
                                          label: segment.label,
                                          clock: segment.clockRange,
                                          duration: segment.duration,
                                      },
                                  )
                                : `${segment.label} · ${segment.clockRange} · ${segment.duration}`;

                        return (
                            <Tooltip key={`${segment.id}-${segment.from}`}>
                                <TooltipTrigger asChild>
                                    <button
                                        type="button"
                                        aria-label={tooltip}
                                        onMouseEnter={() =>
                                            hoverSegment(segment.id)
                                        }
                                        onMouseLeave={() => hoverSegment(null)}
                                        onFocus={() => hoverSegment(segment.id)}
                                        onBlur={() => hoverSegment(null)}
                                        onClick={
                                            onSegmentSelect === undefined
                                                ? undefined
                                                : () =>
                                                      onSegmentSelect(
                                                          segment.id,
                                                      )
                                        }
                                        className={cn(
                                            'absolute inset-y-0 origin-left animate-grow rounded-[6px] ring-1 ring-card transition-opacity ring-inset focus-visible:z-10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:animate-none',
                                            KIND_FILLS[segment.kind],
                                            onSegmentSelect === undefined
                                                ? 'cursor-default'
                                                : 'cursor-pointer',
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
                                        ? ` · ${t('manual time')}`
                                        : ''}
                                </TooltipContent>
                            </Tooltip>
                        );
                    })}

                    {blends.map((blend) => (
                        <span
                            key={blend.id}
                            aria-hidden="true"
                            className={cn(
                                'pointer-events-none absolute inset-y-0 rounded-[6px]',
                                BLEND_FILLS[blend.kind],
                            )}
                            style={{
                                left: `${percent(blend.from)}%`,
                                width: `${Math.max(0.4, percent(blend.to) - percent(blend.from))}%`,
                            }}
                        />
                    ))}
                </fieldset>

                <div aria-hidden="true" className="relative h-4.5">
                    {ticks.map((hour, index) => (
                        <span
                            key={hour}
                            className={cn(
                                'absolute font-mono text-xs/[18px] font-medium whitespace-nowrap text-muted-foreground',
                                compact &&
                                    index % 2 === 1 &&
                                    '@max-[520px]:hidden',
                                hour === rangeStart && 'translate-x-0',
                                hour === rangeEnd && '-translate-x-full',
                                hour !== rangeStart &&
                                    hour !== rangeEnd &&
                                    '-translate-x-1/2',
                            )}
                            style={{ left: `${percent(hour)}%` }}
                        >
                            {hourLabel(hour, timeFormat, locale)}
                        </span>
                    ))}
                </div>
            </div>
        </div>
    );
}

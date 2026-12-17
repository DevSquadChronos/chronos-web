import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    daysOf,
    monthLabel,
    monthOf,
    shiftMonth,
    weekdayLabels,
} from '@/lib/calendar';
import { useFormat } from '@/lib/format';
import { isWeekend } from '@/lib/time-off';
import { cn } from '@/lib/utils';
import type { BookedDay } from '@/types/time-off';

export type DateRange = {
    readonly start: string | null;
    readonly end: string | null;
};

type Props = {
    readonly range: DateRange;
    readonly today: string;
    /** `single` picks one day per click; `range` takes a first and a last day. */
    readonly mode: 'range' | 'single';
    readonly booked: readonly BookedDay[];
    readonly onChange: (range: DateRange) => void;
};

const WEEK_STARTS_ON_MONDAY = 1;

const NAV_BUTTON_CLASSES =
    'flex size-8 items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:pointer-events-none disabled:opacity-30';

const MARKER_CLASSES: Record<BookedDay['status'], string> = {
    approved: 'bg-teal-500 dark:bg-teal-400',
    pending: 'bg-amber-500 dark:bg-amber-400',
};

export default function DateRangePicker({
    range,
    today,
    mode,
    booked,
    onChange,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const [month, setMonth] = useState(monthOf(today));
    const lastDay = `${Number(today.slice(0, 4)) + 1}${today.slice(4)}`;
    const lastMonth = monthOf(lastDay);
    const dayName = new Intl.DateTimeFormat(locale, {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    });
    const [hovered, setHovered] = useState<string | null>(null);
    const bookedByDate = new Map(booked.map((day) => [day.date, day.status]));

    const pick = (day: string) => {
        if (mode === 'single') {
            onChange({ start: day, end: day });

            return;
        }

        if (range.start === null || range.end !== null) {
            onChange({ start: day, end: null });

            return;
        }

        onChange(
            day < range.start
                ? { start: day, end: range.start }
                : { start: range.start, end: day },
        );
    };

    const previewEnd =
        mode === 'range' &&
        range.start !== null &&
        range.end === null &&
        hovered !== null
            ? hovered
            : range.end;
    const lower =
        range.start !== null && previewEnd !== null && previewEnd < range.start
            ? previewEnd
            : range.start;
    const upper =
        range.start !== null && previewEnd !== null && previewEnd < range.start
            ? range.start
            : (previewEnd ?? range.start);

    return (
        <div>
            <div className="flex items-center justify-between pb-3">
                <button
                    type="button"
                    aria-label={t('Previous month')}
                    disabled={month <= monthOf(today)}
                    onClick={() => setMonth(shiftMonth(month, -1))}
                    className={NAV_BUTTON_CLASSES}
                >
                    <ChevronLeft className="size-4" aria-hidden="true" />
                </button>

                <span className="text-sm font-semibold text-foreground">
                    {monthLabel(month, locale)}
                </span>

                <button
                    type="button"
                    aria-label={t('Next month')}
                    disabled={month >= lastMonth}
                    onClick={() => setMonth(shiftMonth(month, 1))}
                    className={NAV_BUTTON_CLASSES}
                >
                    <ChevronRight className="size-4" aria-hidden="true" />
                </button>
            </div>

            <div className="grid grid-cols-7 pb-1 text-center text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">
                {weekdayLabels(locale, WEEK_STARTS_ON_MONDAY).map(
                    ({ day, label }) => (
                        <span key={day}>{label}</span>
                    ),
                )}
            </div>

            <div
                className="grid grid-cols-7 gap-y-0.5 pt-2"
                onMouseLeave={() => setHovered(null)}
            >
                {daysOf(month, WEEK_STARTS_ON_MONDAY).map((day, cell) => {
                    if (day === null) {
                        return <span key={`empty-${cell}`} />;
                    }

                    const isStart = day === lower;
                    const isEnd = day === upper;
                    const isEndpoint = isStart || isEnd;
                    const isBetween =
                        lower !== null &&
                        upper !== null &&
                        day > lower &&
                        day < upper;
                    const inBand = lower !== upper && (isEndpoint || isBetween);
                    const column = cell % 7;
                    const isPast = day < today || day > lastDay;
                    const weekend = isWeekend(day);
                    const marker = weekend ? undefined : bookedByDate.get(day);
                    const name = dayName.format(new Date(`${day}T00:00:00Z`));
                    let ariaLabel = name;

                    if (marker === 'approved') {
                        ariaLabel = t('{{day}}, time off approved', {
                            day: name,
                        });
                    } else if (marker === 'pending') {
                        ariaLabel = t('{{day}}, time off pending', {
                            day: name,
                        });
                    } else if (weekend) {
                        ariaLabel = t('{{day}}, weekend', { day: name });
                    }

                    return (
                        <div
                            key={day}
                            className={cn(
                                inBand && 'bg-brand/15 dark:bg-segment/35',
                                inBand &&
                                    (isStart || column === 0) &&
                                    'rounded-l-full',
                                inBand &&
                                    (isEnd || column === 6) &&
                                    'rounded-r-full',
                            )}
                        >
                            <button
                                type="button"
                                aria-pressed={isEndpoint || isBetween}
                                aria-label={ariaLabel}
                                disabled={isPast}
                                data-booked={marker}
                                onClick={() => pick(day)}
                                onMouseEnter={() => setHovered(day)}
                                className={cn(
                                    'relative flex h-10 w-full items-center justify-center rounded-full text-sm font-medium tabular-nums transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                    isEndpoint
                                        ? 'bg-brand font-semibold text-white dark:bg-segment'
                                        : isBetween
                                          ? 'font-semibold text-brand'
                                          : isPast
                                            ? 'cursor-not-allowed text-muted-foreground/40'
                                            : weekend
                                              ? 'text-muted-foreground hover:bg-accent'
                                              : 'text-foreground hover:bg-accent',
                                    day === today && !isEndpoint && !isBetween
                                        ? 'font-semibold ring-1 ring-ring ring-inset'
                                        : '',
                                )}
                            >
                                {Number(day.slice(8))}
                                {marker === undefined ? null : (
                                    <span
                                        aria-hidden="true"
                                        className={cn(
                                            'absolute bottom-1 size-1 rounded-full',
                                            isEndpoint
                                                ? 'bg-white'
                                                : MARKER_CLASSES[marker],
                                        )}
                                    />
                                )}
                            </button>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

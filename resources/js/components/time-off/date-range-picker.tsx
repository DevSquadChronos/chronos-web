import type { TFunction } from 'i18next';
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

/** Placeholders for the blank cells before the first day of the month (at most six). */
const BLANK_SLOTS = ['a', 'b', 'c', 'd', 'e', 'f'];

type DayState = {
    readonly isEndpoint: boolean;
    readonly isBetween: boolean;
    readonly isPast: boolean;
    readonly weekend: boolean;
};

function dayToneClasses({
    isEndpoint,
    isBetween,
    isPast,
    weekend,
}: DayState): string {
    if (isEndpoint) {
        return 'bg-brand font-semibold text-white dark:bg-segment';
    }

    if (isBetween) {
        return 'font-semibold text-brand';
    }

    if (isPast) {
        return 'cursor-not-allowed text-muted-foreground/40';
    }

    return weekend
        ? 'text-muted-foreground hover:bg-accent'
        : 'text-foreground hover:bg-accent';
}

function dayAriaLabel(
    t: TFunction,
    name: string,
    marker: BookedDay['status'] | undefined,
    weekend: boolean,
): string {
    if (marker === 'approved') {
        return t('{{day}}, time off approved', { day: name });
    }

    if (marker === 'pending') {
        return t('{{day}}, time off pending', { day: name });
    }

    if (weekend) {
        return t('{{day}}, weekend', { day: name });
    }

    return name;
}

type CalendarDayProps = {
    readonly day: string;
    readonly today: string;
    readonly lastDay: string;
    /** Column in the week row, 0 to 6, used to round the band at row edges. */
    readonly column: number;
    readonly isStart: boolean;
    readonly isEnd: boolean;
    readonly isBetween: boolean;
    /** Whether the selection spans more than one day. */
    readonly hasBand: boolean;
    readonly marker: BookedDay['status'] | undefined;
    readonly dayName: Intl.DateTimeFormat;
    readonly onPick: (day: string) => void;
    readonly onHover: (day: string) => void;
};

function CalendarDay({
    day,
    today,
    lastDay,
    column,
    isStart,
    isEnd,
    isBetween,
    hasBand,
    marker,
    dayName,
    onPick,
    onHover,
}: CalendarDayProps) {
    const { t } = useTranslation();
    const isEndpoint = isStart || isEnd;
    const inBand = hasBand && (isEndpoint || isBetween);
    const isPast = day < today || day > lastDay;
    const weekend = isWeekend(day);
    const ariaLabel = dayAriaLabel(
        t,
        dayName.format(new Date(`${day}T00:00:00Z`)),
        marker,
        weekend,
    );

    return (
        <div
            className={cn(
                inBand && 'bg-brand/15 dark:bg-segment/35',
                inBand && (isStart || column === 0) && 'rounded-l-full',
                inBand && (isEnd || column === 6) && 'rounded-r-full',
            )}
        >
            <button
                type="button"
                aria-pressed={isEndpoint || isBetween}
                aria-label={ariaLabel}
                disabled={isPast}
                data-booked={marker}
                onClick={() => onPick(day)}
                onMouseEnter={() => onHover(day)}
                className={cn(
                    'relative flex h-10 w-full items-center justify-center rounded-full text-sm font-medium tabular-nums transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                    dayToneClasses({ isEndpoint, isBetween, isPast, weekend }),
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
                            isEndpoint ? 'bg-white' : MARKER_CLASSES[marker],
                        )}
                    />
                )}
            </button>
        </div>
    );
}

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
    const days = daysOf(month, WEEK_STARTS_ON_MONDAY);
    const leadingBlanks = days.findIndex((day) => day !== null);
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
                {BLANK_SLOTS.slice(0, leadingBlanks).map((slot) => (
                    <span key={slot} />
                ))}
                {days.slice(leadingBlanks).map((day, offset) => {
                    if (day === null) {
                        return null;
                    }

                    const isStart = day === lower;
                    const isEnd = day === upper;
                    const isBetween =
                        lower !== null &&
                        upper !== null &&
                        day > lower &&
                        day < upper;

                    return (
                        <CalendarDay
                            key={day}
                            day={day}
                            today={today}
                            lastDay={lastDay}
                            column={(leadingBlanks + offset) % 7}
                            isStart={isStart}
                            isEnd={isEnd}
                            isBetween={isBetween}
                            hasBand={lower !== upper}
                            marker={
                                isWeekend(day)
                                    ? undefined
                                    : bookedByDate.get(day)
                            }
                            dayName={dayName}
                            onPick={pick}
                            onHover={setHovered}
                        />
                    );
                })}
            </div>
        </div>
    );
}

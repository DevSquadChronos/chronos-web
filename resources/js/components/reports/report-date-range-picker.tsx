import {
    CalendarDays,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
} from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { usePortalContainer } from '@/hooks/use-portal-container';
import type { ReportRange } from '@/hooks/use-report-query';
import {
    daysOf,
    monthLabel,
    monthOf,
    shiftMonth,
    startOfMonth,
    startOfWeek,
} from '@/lib/calendar';
import { shiftDate, todayIn } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type { ReportPeriod } from '@/types/reports';

type Props = {
    readonly startDate: string;
    readonly endDate: string;
    readonly timezone: string;
    readonly onApply: (range: ReportRange) => void;
};

type Draft = {
    start: string;
    end: string | null;
};

const MAX_RANGE_DAYS = 31;

const WEEKDAYS = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];

const NAV_BUTTON_CLASSES =
    'inline-flex size-8 items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:pointer-events-none disabled:opacity-30';

function presetsFor(today: string) {
    const thisWeek = startOfWeek(today);

    return [
        {
            period: 'yesterday',
            label: 'Yesterday',
            start: shiftDate(today, -1),
            end: shiftDate(today, -1),
        },
        {
            period: 'this-week',
            label: 'This week',
            start: thisWeek,
            end: today,
        },
        {
            period: 'last-week',
            label: 'Last week',
            start: shiftDate(thisWeek, -7),
            end: shiftDate(thisWeek, -1),
        },
        {
            period: 'this-month',
            label: 'This month',
            start: startOfMonth(today),
            end: today,
        },
    ] satisfies readonly {
        period: ReportPeriod;
        label: string;
        start: string;
        end: string;
    }[];
}

function dayMonth(date: string): string {
    const month = new Date(`${date}T00:00:00Z`).toLocaleDateString('en-US', {
        month: 'short',
        timeZone: 'UTC',
    });

    return `${Number(date.slice(8))} ${month}`;
}

function rangeLabel(start: string, end: string): string {
    const year = end.slice(0, 4);

    if (start === end) {
        return `${dayMonth(end)} ${year}`;
    }

    const startYear = start.slice(0, 4) === year ? '' : ` ${start.slice(0, 4)}`;

    return `${dayMonth(start)}${startYear} – ${dayMonth(end)} ${year}`;
}

function daysBetween(start: string, end: string): number {
    return (
        Math.round(
            (Date.parse(`${end}T00:00:00Z`) -
                Date.parse(`${start}T00:00:00Z`)) /
                86_400_000,
        ) + 1
    );
}

export default function ReportDateRangePicker({
    startDate,
    endDate,
    timezone,
    onApply,
}: Props) {
    const [open, setOpen] = useState(false);
    const [month, setMonth] = useState(monthOf(endDate));
    const [draft, setDraft] = useState<Draft>({
        start: startDate,
        end: endDate,
    });
    const portalContainer = usePortalContainer();

    const today = todayIn(timezone);
    const presets = presetsFor(today);
    const isPickingEnd = draft.end === null;
    const earliest = isPickingEnd
        ? shiftDate(draft.start, -(MAX_RANGE_DAYS - 1))
        : null;
    const latest = isPickingEnd
        ? shiftDate(draft.start, MAX_RANGE_DAYS - 1)
        : null;
    const selectedEnd = draft.end ?? draft.start;

    const toggle = (next: boolean) => {
        setOpen(next);

        if (next) {
            setDraft({ start: startDate, end: endDate });
            setMonth(monthOf(endDate));
        }
    };

    const pick = (day: string) => {
        setDraft((current) => {
            if (current.end !== null) {
                return { start: day, end: null };
            }

            return day < current.start
                ? { start: day, end: current.start }
                : { start: current.start, end: day };
        });
    };

    const apply = () => {
        if (draft.end === null) {
            return;
        }

        setOpen(false);

        if (draft.start === startDate && draft.end === endDate) {
            return;
        }

        const preset = presets.find(
            (candidate) =>
                candidate.start === draft.start && candidate.end === draft.end,
        );

        onApply(
            preset === undefined
                ? { start: draft.start, end: draft.end }
                : { period: preset.period },
        );
    };

    return (
        <Popover open={open} onOpenChange={toggle}>
            <PopoverTrigger asChild>
                <button
                    type="button"
                    className="group inline-flex h-10 shrink-0 items-center gap-2 rounded-full border border-input bg-card px-4 text-sm font-medium text-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none data-[state=open]:border-ring"
                >
                    <CalendarDays
                        aria-hidden="true"
                        className="size-4 shrink-0 text-muted-foreground"
                    />
                    {rangeLabel(startDate, endDate)}
                    <ChevronDown
                        aria-hidden="true"
                        className="size-4 shrink-0 opacity-50 transition-transform group-data-[state=open]:rotate-180"
                    />
                </button>
            </PopoverTrigger>

            <PopoverContent
                container={portalContainer}
                align="start"
                className="flex w-[296px] flex-col gap-3 rounded-2xl p-4"
            >
                <div className="flex flex-wrap gap-1.5">
                    {presets.map((preset) => {
                        const isActive =
                            draft.start === preset.start &&
                            draft.end === preset.end;

                        return (
                            <button
                                key={preset.period}
                                type="button"
                                aria-pressed={isActive}
                                onClick={() => {
                                    setDraft({
                                        start: preset.start,
                                        end: preset.end,
                                    });
                                    setMonth(monthOf(preset.end));
                                }}
                                className={cn(
                                    'h-8 rounded-full px-3 text-[13px]/[18px] font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                    isActive
                                        ? 'bg-accent text-brand'
                                        : 'bg-muted text-body hover:bg-accent',
                                )}
                            >
                                {preset.label}
                            </button>
                        );
                    })}
                </div>

                <div className="flex items-center justify-between">
                    <button
                        type="button"
                        aria-label="Previous month"
                        onClick={() => setMonth(shiftMonth(month, -1))}
                        className={NAV_BUTTON_CLASSES}
                    >
                        <ChevronLeft aria-hidden="true" className="size-4" />
                    </button>
                    <span className="text-sm font-bold text-foreground">
                        {monthLabel(month)}
                    </span>
                    <button
                        type="button"
                        aria-label="Next month"
                        onClick={() => setMonth(shiftMonth(month, 1))}
                        disabled={month >= monthOf(today)}
                        className={NAV_BUTTON_CLASSES}
                    >
                        <ChevronRight aria-hidden="true" className="size-4" />
                    </button>
                </div>

                <div>
                    <div className="grid grid-cols-7 pb-1 text-center text-xs/4 font-bold tracking-[0.08em] text-muted-foreground uppercase">
                        {WEEKDAYS.map((weekday) => (
                            <span key={weekday}>{weekday}</span>
                        ))}
                    </div>

                    <div className="grid grid-cols-7 gap-y-1">
                        {daysOf(month, true).map((day, cell) => {
                            if (day === null) {
                                return <span key={`empty-${cell}`} />;
                            }

                            const isStart = day === draft.start;
                            const isEnd = day === selectedEnd;
                            const isBetween =
                                day > draft.start && day < selectedEnd;

                            return (
                                <button
                                    key={day}
                                    type="button"
                                    onClick={() => pick(day)}
                                    disabled={
                                        day > today ||
                                        (earliest !== null && day < earliest) ||
                                        (latest !== null && day > latest)
                                    }
                                    className={cn(
                                        'h-10 text-sm font-medium tabular-nums transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-30',
                                        isStart || isEnd
                                            ? 'bg-primary text-primary-foreground'
                                            : isBetween
                                              ? 'bg-accent text-brand'
                                              : 'rounded-full text-foreground hover:bg-accent',
                                        isStart && 'rounded-l-full',
                                        isEnd && 'rounded-r-full',
                                        day === today &&
                                            !isStart &&
                                            !isEnd &&
                                            'font-bold text-brand',
                                    )}
                                >
                                    {Number(day.slice(8))}
                                </button>
                            );
                        })}
                    </div>
                </div>

                <div className="flex items-center justify-between border-t border-divider pt-3">
                    <span className="text-sm text-muted-foreground">
                        {draft.end === null
                            ? 'Pick the end'
                            : `${daysBetween(draft.start, draft.end)} ${daysBetween(draft.start, draft.end) === 1 ? 'day' : 'days'}`}
                    </span>
                    <Button
                        size="sm"
                        className="rounded-full"
                        disabled={draft.end === null}
                        onClick={apply}
                    >
                        Apply
                    </Button>
                </div>
            </PopoverContent>
        </Popover>
    );
}

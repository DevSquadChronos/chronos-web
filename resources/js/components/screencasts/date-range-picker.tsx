import { CalendarIcon } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { usePortalContainer } from '@/hooks/use-portal-container';
import {
    daysOf,
    endOfMonth,
    monthLabel,
    monthOf,
    shiftMonth,
    startOfMonth,
    startOfWeek,
    weekdayLabels,
} from '@/lib/calendar';
import { useFormat } from '@/lib/format';
import { shiftDate, todayIn } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type { ScreencastsShortcut, ScreencastsView } from '@/types/screencasts';

type Translate = (key: string) => string;

function buildShortcuts(
    today: string,
    translate: Translate,
): readonly ScreencastsShortcut[] {
    const thisWeek = startOfWeek(today);
    const previousWeek = shiftDate(thisWeek, -7);
    const thisMonth = startOfMonth(today);
    const previousMonth = startOfMonth(shiftDate(thisMonth, -1));

    return [
        {
            label: translate('Today'),
            view: 'day',
            start: today,
            end: today,
        },
        {
            label: translate('Yesterday'),
            view: 'day',
            start: shiftDate(today, -1),
            end: shiftDate(today, -1),
        },
        {
            label: translate('This week'),
            view: 'week',
            start: thisWeek,
            end: shiftDate(thisWeek, 6),
        },
        {
            label: translate('Previous week'),
            view: 'week',
            start: previousWeek,
            end: shiftDate(previousWeek, 6),
        },
        {
            label: translate('This month'),
            view: 'month',
            start: thisMonth,
            end: endOfMonth(thisMonth),
        },
        {
            label: translate('Previous month'),
            view: 'month',
            start: previousMonth,
            end: endOfMonth(previousMonth),
        },
        {
            label: translate('Last 7 days'),
            view: 'range',
            start: shiftDate(today, -6),
            end: today,
        },
        {
            label: translate('Last 30 days'),
            view: 'range',
            start: shiftDate(today, -29),
            end: today,
        },
    ];
}

/** Placeholders for the blank cells before the first day of the month (at most six). */
const BLANK_SLOTS = ['a', 'b', 'c', 'd', 'e', 'f'];

/**
 * The days to highlight: the committed range, or the anchor and the hovered
 * day while a new range is being picked.
 */
function selectedBounds(
    anchor: string | null,
    previewEnd: string | null,
    rangeStart: string,
    rangeEnd: string,
): [string, string] {
    if (anchor === null || previewEnd === null) {
        return [rangeStart, rangeEnd];
    }

    return previewEnd < anchor ? [previewEnd, anchor] : [anchor, previewEnd];
}

function shortcutToneClasses(isSelected: boolean, onTop: boolean): string {
    if (isSelected) {
        return onTop
            ? 'bg-accent font-medium text-brand'
            : 'bg-indigo-600 font-medium text-white';
    }

    return onTop
        ? 'bg-muted text-foreground hover:bg-accent'
        : 'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800';
}

type TriggerProps =
    | { readonly label: string; readonly trigger?: never }
    | { readonly trigger: ReactNode; readonly label?: never };

type Props = TriggerProps & {
    readonly view: ScreencastsView;
    readonly rangeStart: string;
    readonly rangeEnd: string;
    readonly timezone: string;
    readonly align?: 'start' | 'center' | 'end';
    readonly maxRangeDays: number;
    readonly shortcuts?: readonly ScreencastsShortcut[];
    readonly shortcutsPlacement?: 'side' | 'top';
    readonly onSelect: (rangeStart: string, rangeEnd: string) => void;
    readonly onShortcut: (shortcut: ScreencastsShortcut) => void;
};

export default function DateRangePicker({
    view,
    rangeStart,
    rangeEnd,
    label,
    trigger,
    timezone,
    align = 'center',
    maxRangeDays,
    shortcuts: customShortcuts,
    shortcutsPlacement = 'side',
    onSelect,
    onShortcut,
}: Props) {
    const [open, setOpen] = useState(false);
    const [month, setMonth] = useState(monthOf(rangeEnd));
    const [anchor, setAnchor] = useState<string | null>(null);
    const [hovered, setHovered] = useState<string | null>(null);
    const portalContainer = usePortalContainer();
    const { locale } = useFormat();
    const { t } = useTranslation();

    const shortcutsOnTop = shortcutsPlacement === 'top';
    const today = todayIn(timezone);
    const shortcuts = customShortcuts ?? buildShortcuts(today, t);
    const earliest = anchor === null ? null : shiftDate(anchor, -maxRangeDays);
    const latest = anchor === null ? null : shiftDate(anchor, maxRangeDays);

    const toggle = (next: boolean) => {
        setOpen(next);
        setAnchor(null);
        setHovered(null);

        if (next) {
            setMonth(monthOf(rangeEnd));
        }
    };

    const select = (value: string) => {
        if (anchor === null) {
            setAnchor(value);

            return;
        }

        const [start, end] = value < anchor ? [value, anchor] : [anchor, value];

        setOpen(false);
        setAnchor(null);
        setHovered(null);

        if (start !== rangeStart || end !== rangeEnd) {
            onSelect(start, end);
        }
    };

    const selectShortcut = (shortcut: ScreencastsShortcut) => {
        setOpen(false);
        setAnchor(null);
        setHovered(null);
        onShortcut(shortcut);
    };

    const [selectedStart, selectedEnd] = selectedBounds(
        anchor,
        hovered ?? anchor,
        rangeStart,
        rangeEnd,
    );
    const days = daysOf(month);
    const leadingBlanks = days.findIndex((day) => day !== null);

    return (
        <Popover open={open} onOpenChange={toggle}>
            <PopoverTrigger asChild>
                {trigger ?? (
                    <button
                        type="button"
                        aria-label={t('Change the date range')}
                        className="flex h-9 items-center gap-2 rounded-md px-2 text-slate-600 transition-colors hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:text-slate-300 dark:hover:bg-slate-800 dark:focus-visible:ring-indigo-400"
                    >
                        <CalendarIcon className="size-4 shrink-0 text-slate-400" />
                        <span className="min-w-32 text-center">{label}</span>
                    </button>
                )}
            </PopoverTrigger>

            <PopoverContent
                container={portalContainer}
                align={align}
                className={cn(
                    'flex w-auto gap-3 p-3',
                    shortcutsOnTop && 'flex-col',
                )}
            >
                <div
                    className={
                        shortcutsOnTop
                            ? 'flex w-66 flex-wrap gap-1.5'
                            : 'flex w-36 shrink-0 flex-col gap-1 border-r border-slate-200 pr-3 dark:border-slate-700'
                    }
                >
                    {shortcuts.map((shortcut) => (
                        <button
                            key={shortcut.label}
                            type="button"
                            onClick={() => selectShortcut(shortcut)}
                            className={cn(
                                shortcutsOnTop
                                    ? 'rounded-full px-3 py-1.5 text-[13px]'
                                    : 'rounded-md px-2 py-1.5 text-left text-sm',
                                'transition-colors',
                                shortcutToneClasses(
                                    shortcut.view === view &&
                                        shortcut.start === rangeStart &&
                                        shortcut.end === rangeEnd,
                                    shortcutsOnTop,
                                ),
                            )}
                        >
                            {shortcut.label}
                        </button>
                    ))}
                </div>

                <div className="w-66">
                    <div className="flex items-center justify-between pb-2">
                        <button
                            type="button"
                            aria-label={t('Previous month')}
                            onClick={() => setMonth(shiftMonth(month, -1))}
                            className="rounded-md px-2 py-1 text-slate-500 transition-colors hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800"
                        >
                            &lsaquo;
                        </button>

                        <span className="text-sm font-medium text-slate-900 dark:text-slate-100">
                            {monthLabel(month, locale)}
                        </span>

                        <button
                            type="button"
                            aria-label={t('Next month')}
                            onClick={() => setMonth(shiftMonth(month, 1))}
                            disabled={month >= monthOf(today)}
                            className="rounded-md px-2 py-1 text-slate-500 transition-colors hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-40 dark:text-slate-400 dark:hover:bg-slate-800"
                        >
                            &rsaquo;
                        </button>
                    </div>

                    <div className="grid grid-cols-7 gap-1 text-center text-xs text-slate-400 dark:text-slate-500">
                        {weekdayLabels(locale).map(({ day, label }) => (
                            <span key={day}>{label}</span>
                        ))}
                    </div>

                    <div
                        className="grid grid-cols-7 gap-1 pt-1"
                        onMouseLeave={() => setHovered(null)}
                    >
                        {BLANK_SLOTS.slice(0, leadingBlanks).map((slot) => (
                            <span key={slot} />
                        ))}
                        {days.slice(leadingBlanks).map((day) => {
                            if (day === null) {
                                return null;
                            }

                            const isEdge =
                                day === selectedStart || day === selectedEnd;
                            const isBetween =
                                day > selectedStart && day < selectedEnd;

                            return (
                                <button
                                    key={day}
                                    type="button"
                                    onClick={() => select(day)}
                                    onMouseEnter={() => setHovered(day)}
                                    onFocus={() => setHovered(day)}
                                    disabled={
                                        day > today ||
                                        (earliest !== null && day < earliest) ||
                                        (latest !== null && day > latest)
                                    }
                                    className={cn(
                                        'rounded-md py-1.5 text-sm transition-colors disabled:cursor-not-allowed disabled:opacity-30',
                                        isEdge &&
                                            'bg-indigo-600 font-medium text-white',
                                        isBetween &&
                                            'bg-indigo-50 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200',
                                        !isEdge &&
                                            !isBetween &&
                                            'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800',
                                        day === today &&
                                            !isEdge &&
                                            'font-medium text-indigo-600 dark:text-indigo-400',
                                    )}
                                >
                                    {Number(day.slice(8))}
                                </button>
                            );
                        })}
                    </div>
                </div>
            </PopoverContent>
        </Popover>
    );
}

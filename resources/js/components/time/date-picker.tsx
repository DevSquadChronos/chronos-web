import { CalendarIcon } from 'lucide-react';
import { useState } from 'react';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { usePortalContainer } from '@/hooks/use-portal-container';
import {
    daysOf,
    monthLabel,
    monthOf,
    shiftMonth,
    WEEKDAYS,
} from '@/lib/calendar';
import { formatDayLabel, todayIn } from '@/lib/time-entries';
import { cn } from '@/lib/utils';

type Props = {
    readonly date: string;
    readonly timezone: string;
    readonly onSelect: (date: string) => void;
};

export default function DatePicker({ date, timezone, onSelect }: Props) {
    const [open, setOpen] = useState(false);
    const [month, setMonth] = useState(monthOf(date));
    const portalContainer = usePortalContainer();

    const today = todayIn(timezone);

    const toggle = (next: boolean) => {
        setOpen(next);

        if (next) {
            setMonth(monthOf(date));
        }
    };

    const select = (value: string) => {
        setOpen(false);

        if (value !== date) {
            onSelect(value);
        }
    };

    return (
        <Popover open={open} onOpenChange={toggle}>
            <PopoverTrigger asChild>
                <button
                    type="button"
                    aria-label="Change the day"
                    className="flex h-9 items-center gap-2 rounded-md px-2 text-slate-600 transition-colors hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:text-slate-300 dark:hover:bg-slate-800 dark:focus-visible:ring-indigo-400"
                >
                    <CalendarIcon className="size-4 shrink-0 text-slate-400" />
                    <span className="min-w-32 text-center">
                        {formatDayLabel(date, timezone)}
                    </span>
                </button>
            </PopoverTrigger>

            <PopoverContent
                container={portalContainer}
                align="center"
                className="w-72 p-3"
            >
                <div className="flex items-center justify-between pb-2">
                    <button
                        type="button"
                        aria-label="Previous month"
                        onClick={() => setMonth(shiftMonth(month, -1))}
                        className="rounded-md px-2 py-1 text-slate-500 transition-colors hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800"
                    >
                        &lsaquo;
                    </button>

                    <span className="text-sm font-medium text-slate-900 dark:text-slate-100">
                        {monthLabel(month)}
                    </span>

                    <button
                        type="button"
                        aria-label="Next month"
                        onClick={() => setMonth(shiftMonth(month, 1))}
                        disabled={month >= monthOf(today)}
                        className="rounded-md px-2 py-1 text-slate-500 transition-colors hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-40 dark:text-slate-400 dark:hover:bg-slate-800"
                    >
                        &rsaquo;
                    </button>
                </div>

                <div className="grid grid-cols-7 gap-1 text-center text-xs text-slate-400 dark:text-slate-500">
                    {WEEKDAYS.map((weekday) => (
                        <span key={weekday}>{weekday}</span>
                    ))}
                </div>

                <div className="grid grid-cols-7 gap-1 pt-1">
                    {daysOf(month).map((day, cell) =>
                        day === null ? (
                            <span key={`empty-${cell}`} />
                        ) : (
                            <button
                                key={day}
                                type="button"
                                onClick={() => select(day)}
                                disabled={day > today}
                                className={cn(
                                    'rounded-md py-1.5 text-sm transition-colors disabled:cursor-not-allowed disabled:opacity-30',
                                    day === date
                                        ? 'bg-indigo-600 font-medium text-white'
                                        : 'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800',
                                    day === today && day !== date
                                        ? 'font-medium text-indigo-600 dark:text-indigo-400'
                                        : '',
                                )}
                            >
                                {Number(day.slice(8))}
                            </button>
                        ),
                    )}
                </div>

                <button
                    type="button"
                    onClick={() => select(today)}
                    className="mt-2 w-full rounded-md py-1.5 text-sm text-slate-600 transition-colors hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800"
                >
                    Today
                </button>
            </PopoverContent>
        </Popover>
    );
}

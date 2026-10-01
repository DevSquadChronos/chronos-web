import { ChevronLeftIcon, ChevronRightIcon } from 'lucide-react';
import DateRangePicker from '@/components/screencasts/date-range-picker';
import { todayIn } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type { ScreencastsShortcut, ScreencastsView } from '@/types/screencasts';

function formatLabel(rangeStart: string, rangeEnd: string): string {
    const start = new Date(`${rangeStart}T00:00:00Z`);
    const end = new Date(`${rangeEnd}T00:00:00Z`);
    const sameMonth =
        start.getUTCMonth() === end.getUTCMonth() &&
        start.getUTCFullYear() === end.getUTCFullYear();

    const dayMonth = (date: Date, withYear: boolean) =>
        date.toLocaleDateString('en-US', {
            month: 'short',
            day: 'numeric',
            year: withYear ? 'numeric' : undefined,
            timeZone: 'UTC',
        });

    if (rangeStart === rangeEnd) {
        return dayMonth(start, true);
    }

    return sameMonth
        ? `${start.toLocaleDateString('en-US', { month: 'short', timeZone: 'UTC' })} ${start.getUTCDate()} – ${end.getUTCDate()}, ${end.getUTCFullYear()}`
        : `${dayMonth(start, false)} – ${dayMonth(end, true)}`;
}

type Props = Readonly<{
    view: ScreencastsView;
    rangeStart: string;
    rangeEnd: string;
    timezone: string;
    maxRangeDays: number;
    onShortcut: (shortcut: ScreencastsShortcut) => void;
    onRangeSelect: (rangeStart: string, rangeEnd: string) => void;
    onStep: (direction: -1 | 1) => void;
}>;

export default function RangeSwitcher({
    view,
    rangeStart,
    rangeEnd,
    timezone,
    maxRangeDays,
    onRangeSelect,
    onShortcut,
    onStep,
}: Props) {
    const isRange = view === 'range';
    const isAtToday = rangeEnd >= todayIn(timezone);

    return (
        <div className="flex flex-wrap items-center gap-2">
            <div className="flex items-center gap-1">
                <button
                    type="button"
                    onClick={() => onStep(-1)}
                    aria-label="Go to the previous period"
                    className={cn(
                        'rounded-md p-1 text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100',
                        isRange && 'invisible',
                    )}
                >
                    <ChevronLeftIcon className="size-5" />
                </button>

                <DateRangePicker
                    view={view}
                    rangeStart={rangeStart}
                    rangeEnd={rangeEnd}
                    label={formatLabel(rangeStart, rangeEnd)}
                    timezone={timezone}
                    maxRangeDays={maxRangeDays}
                    onSelect={onRangeSelect}
                    onShortcut={onShortcut}
                />

                <button
                    type="button"
                    onClick={() => onStep(1)}
                    disabled={isAtToday}
                    aria-label="Go to the next period"
                    className={cn(
                        'rounded-md p-1 text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-900 disabled:cursor-not-allowed disabled:opacity-40 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100',
                        isRange && 'invisible',
                    )}
                >
                    <ChevronRightIcon className="size-5" />
                </button>
            </div>
        </div>
    );
}

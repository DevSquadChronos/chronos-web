import { ChevronLeftIcon, ChevronRightIcon } from 'lucide-react';
import DateRangePicker from '@/components/screencasts/date-range-picker';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatDateRange } from '@/lib/calendar';
import { todayIn } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type { ScreencastsShortcut, ScreencastsView } from '@/types/screencasts';

const SEGMENT_TRIGGER_CLASSES =
    'h-8 flex-none rounded-lg px-3.5 py-0 text-[13px] text-slate-500 hover:bg-transparent hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-100 data-[state=active]:bg-indigo-700 data-[state=active]:font-semibold data-[state=active]:text-white dark:data-[state=active]:bg-indigo-500 dark:data-[state=active]:text-white aria-selected:bg-indigo-700 aria-selected:font-semibold aria-selected:text-white aria-selected:hover:text-white dark:aria-selected:bg-indigo-500 dark:aria-selected:text-white';

const VIEW_OPTIONS: readonly {
    value: Exclude<ScreencastsView, 'range'>;
    label: string;
}[] = [
    { value: 'day', label: 'Day' },
    { value: 'week', label: 'Week' },
    { value: 'month', label: 'Month' },
];

type Props = Readonly<{
    view: ScreencastsView;
    rangeStart: string;
    rangeEnd: string;
    timezone: string;
    maxRangeDays: number;
    onShortcut: (shortcut: ScreencastsShortcut) => void;
    onRangeSelect: (rangeStart: string, rangeEnd: string) => void;
    onStep: (direction: -1 | 1) => void;
    onViewChange: (view: Exclude<ScreencastsView, 'range'>) => void;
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
    onViewChange,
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
                    label={formatDateRange(rangeStart, rangeEnd)}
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

            <Tabs
                value={view}
                onValueChange={(value) => {
                    if (value !== 'range' && value !== view) {
                        onViewChange(
                            value as Exclude<ScreencastsView, 'range'>,
                        );
                    }
                }}
            >
                <TabsList
                    aria-label="Period"
                    className="h-auto! gap-0.5 overflow-y-hidden rounded-2xl border-slate-400 bg-card p-1 dark:border-slate-500 dark:bg-card"
                >
                    {VIEW_OPTIONS.map((option) => (
                        <TabsTrigger
                            key={option.value}
                            value={option.value}
                            className={SEGMENT_TRIGGER_CLASSES}
                        >
                            {option.label}
                        </TabsTrigger>
                    ))}
                    <DateRangePicker
                        view="range"
                        rangeStart={rangeStart}
                        rangeEnd={rangeEnd}
                        timezone={timezone}
                        align="end"
                        maxRangeDays={maxRangeDays}
                        onSelect={onRangeSelect}
                        onShortcut={onShortcut}
                        trigger={
                            <TabsTrigger
                                value="range"
                                className={SEGMENT_TRIGGER_CLASSES}
                            >
                                Date range
                            </TabsTrigger>
                        }
                    />
                </TabsList>
            </Tabs>
        </div>
    );
}

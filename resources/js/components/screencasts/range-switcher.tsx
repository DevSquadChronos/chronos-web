import { ChevronLeftIcon, ChevronRightIcon } from 'lucide-react';
import { PERIOD_TRIGGER_CLASSES } from '@/components/dashboard/period-tabs';
import DateRangePicker from '@/components/screencasts/date-range-picker';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatDateRange } from '@/lib/calendar';
import { todayIn } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type { ScreencastsShortcut, ScreencastsView } from '@/types/screencasts';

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
                        'rounded-md p-1 text-muted-foreground transition-colors hover:bg-accent hover:text-foreground',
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
                        'rounded-md p-1 text-muted-foreground transition-colors hover:bg-accent hover:text-foreground disabled:cursor-not-allowed disabled:opacity-40',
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
                    className="h-[42px]! gap-0.5 overflow-y-hidden rounded-2xl border border-input bg-card p-1 dark:border-input dark:bg-card"
                >
                    {VIEW_OPTIONS.map((option) => (
                        <TabsTrigger
                            key={option.value}
                            value={option.value}
                            className={PERIOD_TRIGGER_CLASSES}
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
                                className={PERIOD_TRIGGER_CLASSES}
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

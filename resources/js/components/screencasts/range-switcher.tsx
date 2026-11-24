import {
    CalendarIcon,
    ChevronDownIcon,
    ChevronLeftIcon,
    ChevronRightIcon,
} from 'lucide-react';
import { useTranslation } from 'react-i18next';
import DateRangePicker from '@/components/screencasts/date-range-picker';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { SEGMENTED_TRIGGER_CLASSES } from '@/lib/dashboard';
import { todayIn } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type { ScreencastsShortcut, ScreencastsView } from '@/types/screencasts';

const STEP_BUTTON_CLASSES =
    'inline-flex size-8 items-center justify-center rounded-full text-body transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-40';

const SEGMENT_TRIGGER_CLASSES = cn(SEGMENTED_TRIGGER_CLASSES, 'px-3');

const VIEW_OPTIONS: readonly {
    value: Exclude<ScreencastsView, 'range'>;
    labelKey: string;
}[] = [
    { value: 'day', labelKey: 'screencasts.range.day' },
    { value: 'week', labelKey: 'screencasts.range.week' },
    { value: 'month', labelKey: 'screencasts.range.month' },
];

type Props = Readonly<{
    view: ScreencastsView;
    label: string;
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
    label,
    rangeStart,
    rangeEnd,
    timezone,
    maxRangeDays,
    onRangeSelect,
    onShortcut,
    onStep,
    onViewChange,
}: Props) {
    const { t } = useTranslation();
    const isRange = view === 'range';
    const isAtToday = rangeEnd >= todayIn(timezone);

    return (
        <div className="flex flex-wrap items-center gap-3">
            <div className="flex items-center gap-3">
                <button
                    type="button"
                    onClick={() => onStep(-1)}
                    aria-label={t('screencasts.range.previousPeriod')}
                    className={cn(STEP_BUTTON_CLASSES, isRange && 'invisible')}
                >
                    <ChevronLeftIcon className="size-4" />
                </button>

                <DateRangePicker
                    view={view}
                    rangeStart={rangeStart}
                    rangeEnd={rangeEnd}
                    timezone={timezone}
                    maxRangeDays={maxRangeDays}
                    onSelect={onRangeSelect}
                    onShortcut={onShortcut}
                    trigger={
                        <button
                            type="button"
                            aria-label={t('screencasts.range.changeDate', {
                                period: label,
                            })}
                            className="inline-flex h-10 items-center gap-2 rounded-2xl border border-input bg-card px-4 text-[13px]/[13px] font-semibold whitespace-nowrap text-foreground transition-colors hover:border-body focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            <CalendarIcon className="size-4 shrink-0 text-muted-foreground" />
                            {label}
                            <ChevronDownIcon className="size-4 shrink-0 text-muted-foreground" />
                        </button>
                    }
                />

                <button
                    type="button"
                    onClick={() => onStep(1)}
                    disabled={isAtToday}
                    aria-label={t('screencasts.range.nextPeriod')}
                    className={cn(STEP_BUTTON_CLASSES, isRange && 'invisible')}
                >
                    <ChevronRightIcon className="size-4" />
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
                    aria-label={t('screencasts.range.periodAria')}
                    className="h-[42px]! gap-0.5 overflow-y-hidden rounded-2xl border border-input bg-card p-1 dark:border-input dark:bg-card"
                >
                    {VIEW_OPTIONS.map((option) => (
                        <TabsTrigger
                            key={option.value}
                            value={option.value}
                            className={SEGMENT_TRIGGER_CLASSES}
                        >
                            {t(option.labelKey)}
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
                                {t('common.period.dateRange')}
                            </TabsTrigger>
                        }
                    />
                </TabsList>
            </Tabs>
        </div>
    );
}

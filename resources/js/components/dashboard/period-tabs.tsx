import { router, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import DateRangePicker from '@/components/screencasts/date-range-picker';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatDateRange } from '@/lib/calendar';
import {
    PERIOD_OPTIONS,
    SEGMENTED_LIST_CLASSES,
    SEGMENTED_TRIGGER_CLASSES,
} from '@/lib/dashboard';
import { shiftDate, todayIn } from '@/lib/time-entries';
import type { DashboardPeriod, DashboardWindow } from '@/types/dashboard';

const DAYS_AFTER_RANGE_START = 44;

const PRESET_OPTIONS = PERIOD_OPTIONS.filter(
    (option) => option.value !== 'range',
);

type Props = {
    readonly href: string;
    readonly query?: Readonly<Record<string, string | string[]>>;
    readonly period: DashboardPeriod;
    readonly window: Readonly<DashboardWindow>;
    readonly timezone: string;
};

type PageProps = {
    errors: { start?: string; end?: string };
};

type PeriodQuery =
    | { period: Exclude<DashboardPeriod, 'range'> }
    | { period: 'range'; start: string; end: string };

function periodFor(start: string, end: string, today: string): PeriodQuery {
    const yesterday = shiftDate(today, -1);

    if (start === end && end === today) {
        return { period: 'today' };
    }

    if (start === end && end === yesterday) {
        return { period: 'yesterday' };
    }

    if (end === today && start === shiftDate(today, -6)) {
        return { period: '7d' };
    }

    if (end === today && start === shiftDate(today, -29)) {
        return { period: '30d' };
    }

    return { period: 'range', start, end };
}

export default function PeriodTabs({
    href,
    query = {},
    period,
    window,
    timezone,
}: Props) {
    const { errors } = usePage<PageProps>().props;
    const today = todayIn(timezone);

    const visit = (periodQuery: PeriodQuery) => {
        router.get(
            href,
            { ...query, ...periodQuery },
            {
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const selectPeriod = (value: string) => {
        if (value === 'range' || value === period) {
            return;
        }

        visit({ period: value as Exclude<DashboardPeriod, 'range'> });
    };

    const selectRange = (start: string, end: string) => {
        visit(periodFor(start, end > today ? today : end, today));
    };

    return (
        <div className="flex min-w-0 flex-col items-start gap-1 @min-[1450px]:shrink-0">
            <Tabs
                value={period}
                onValueChange={selectPeriod}
                className="max-w-full"
            >
                <TabsList className={SEGMENTED_LIST_CLASSES}>
                    {PRESET_OPTIONS.map((option) => (
                        <TabsTrigger
                            key={option.value}
                            value={option.value}
                            className={SEGMENTED_TRIGGER_CLASSES}
                        >
                            {option.label}
                        </TabsTrigger>
                    ))}
                    <DateRangePicker
                        view="range"
                        rangeStart={window.startDate}
                        rangeEnd={window.endDate}
                        timezone={timezone}
                        align="end"
                        maxRangeDays={DAYS_AFTER_RANGE_START}
                        onSelect={selectRange}
                        onShortcut={(shortcut) =>
                            selectRange(shortcut.start, shortcut.end)
                        }
                        trigger={
                            <TabsTrigger
                                value="range"
                                aria-label={
                                    period === 'range'
                                        ? `Date range, ${formatDateRange(window.startDate, window.endDate)}`
                                        : 'Date range'
                                }
                                className={SEGMENTED_TRIGGER_CLASSES}
                            >
                                {period === 'range'
                                    ? formatDateRange(
                                          window.startDate,
                                          window.endDate,
                                          false,
                                      )
                                    : 'Date range'}
                            </TabsTrigger>
                        }
                    />
                </TabsList>
            </Tabs>

            <InputError message={errors.start ?? errors.end} />
        </div>
    );
}

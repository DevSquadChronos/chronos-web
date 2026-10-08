import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import DateRangePicker from '@/components/screencasts/date-range-picker';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatDayLabel, todayIn } from '@/lib/time-entries';
import { PERIOD_OPTIONS } from '@/lib/user-dashboard';
import { index as dashboardIndex } from '@/routes/dashboard';
import type {
    UserDashboardPeriod,
    UserDashboardWindow,
} from '@/types/user-dashboard';

const DAYS_AFTER_RANGE_START = 44;

const PERIOD_TRIGGER_CLASSES =
    'text-slate-600 dark:text-slate-300 data-[state=active]:bg-indigo-700 data-[state=active]:text-white data-[state=active]:hover:bg-indigo-700 data-[state=active]:hover:text-white dark:data-[state=active]:bg-indigo-500 dark:data-[state=active]:text-white dark:data-[state=active]:hover:bg-indigo-500';

type Props = {
    readonly organization: string;
    readonly period: UserDashboardPeriod;
    readonly window: Readonly<UserDashboardWindow>;
    readonly timezone: string;
};

type PageProps = {
    errors: { start?: string; end?: string };
};

function rangeLabel(startDate: string, endDate: string, timezone: string) {
    return startDate === endDate
        ? formatDayLabel(startDate, timezone)
        : `${formatDayLabel(startDate, timezone)} – ${formatDayLabel(endDate, timezone)}`;
}

export default function PeriodTabs({
    organization,
    period,
    window,
    timezone,
}: Props) {
    const { errors } = usePage<PageProps>().props;
    const [pickingRange, setPickingRange] = useState(period === 'range');
    const today = todayIn(timezone);

    const visit = (query: {
        period: UserDashboardPeriod;
        start?: string;
        end?: string;
    }) => {
        router.get(dashboardIndex.url({ organization }), query, {
            preserveScroll: true,
            replace: true,
        });
    };

    const selectPeriod = (value: string) => {
        const next = value as UserDashboardPeriod;

        if (next === 'range') {
            setPickingRange(true);

            return;
        }

        setPickingRange(false);
        visit({ period: next });
    };

    const selectRange = (start: string, end: string) => {
        visit({ period: 'range', start, end: end > today ? today : end });
    };

    return (
        <div className="flex flex-col items-start gap-1">
            <div className="flex flex-wrap items-center gap-2">
                <Tabs
                    value={pickingRange ? 'range' : period}
                    onValueChange={selectPeriod}
                >
                    <TabsList>
                        {PERIOD_OPTIONS.map((option) => (
                            <TabsTrigger
                                key={option.value}
                                value={option.value}
                                className={PERIOD_TRIGGER_CLASSES}
                            >
                                {option.label}
                            </TabsTrigger>
                        ))}
                    </TabsList>
                </Tabs>

                {pickingRange ? (
                    <DateRangePicker
                        view="range"
                        rangeStart={window.startDate}
                        rangeEnd={window.endDate}
                        label={
                            period === 'range'
                                ? rangeLabel(
                                      window.startDate,
                                      window.endDate,
                                      timezone,
                                  )
                                : 'Select dates'
                        }
                        timezone={timezone}
                        maxRangeDays={DAYS_AFTER_RANGE_START}
                        onSelect={selectRange}
                        onShortcut={(shortcut) =>
                            selectRange(shortcut.start, shortcut.end)
                        }
                    />
                ) : null}
            </div>

            <InputError message={errors.start ?? errors.end} />
        </div>
    );
}

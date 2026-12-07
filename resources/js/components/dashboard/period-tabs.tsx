import { router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import DateRangePicker from '@/components/screencasts/date-range-picker';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatDateRange, startOfMonth, startOfWeek } from '@/lib/calendar';
import type { PeriodOption } from '@/lib/dashboard';
import {
    PERIOD_OPTIONS,
    SEGMENTED_LIST_CLASSES,
    SEGMENTED_TRIGGER_CLASSES,
} from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { shiftDate, todayIn } from '@/lib/time-entries';
import type { DashboardPeriod, DashboardWindow } from '@/types/dashboard';

const DAYS_AFTER_RANGE_START = 44;

type Props = {
    readonly options?: readonly PeriodOption[];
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

function periodFor(
    start: string,
    end: string,
    today: string,
    allowed: readonly DashboardPeriod[],
): PeriodQuery {
    const presets: readonly [
        Exclude<DashboardPeriod, 'range'>,
        string,
        string,
    ][] = [
        ['today', today, today],
        ['yesterday', shiftDate(today, -1), shiftDate(today, -1)],
        ['7d', shiftDate(today, -6), today],
        ['30d', shiftDate(today, -29), today],
        ['week', startOfWeek(today), today],
        ['month', startOfMonth(today), today],
    ];
    const preset = presets.find(
        ([period, presetStart, presetEnd]) =>
            allowed.includes(period) &&
            presetStart === start &&
            presetEnd === end,
    );

    return preset ? { period: preset[0] } : { period: 'range', start, end };
}

export default function PeriodTabs({
    options = PERIOD_OPTIONS,
    href,
    query = {},
    period,
    window,
    timezone,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const { errors } = usePage<PageProps>().props;
    const today = todayIn(timezone);
    const presets = options.filter((option) => option.value !== 'range');
    const allowed = options.map((option) => option.value);
    const rangeOption = options.find((option) => option.value === 'range');
    const rangeLabel = t(rangeOption?.labelKey ?? 'Date range');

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
        visit(periodFor(start, end > today ? today : end, today, allowed));
    };

    return (
        <div className="flex min-w-0 flex-col items-start gap-1 @min-[1450px]:shrink-0">
            <Tabs
                value={period}
                onValueChange={selectPeriod}
                className="max-w-full"
            >
                <TabsList className={SEGMENTED_LIST_CLASSES}>
                    {presets.map((option) => (
                        <TabsTrigger
                            key={option.value}
                            value={option.value}
                            className={SEGMENTED_TRIGGER_CLASSES}
                        >
                            {t(option.labelKey)}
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
                                        ? `${rangeLabel}, ${formatDateRange(window.startDate, window.endDate, true, locale)}`
                                        : rangeLabel
                                }
                                className={SEGMENTED_TRIGGER_CLASSES}
                            >
                                {period === 'range'
                                    ? formatDateRange(
                                          window.startDate,
                                          window.endDate,
                                          false,
                                          locale,
                                      )
                                    : rangeLabel}
                            </TabsTrigger>
                        }
                    />
                </TabsList>
            </Tabs>

            <InputError message={errors.start ?? errors.end} />
        </div>
    );
}

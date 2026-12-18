import { useForm } from '@inertiajs/react';
import type { TFunction } from 'i18next';
import { CircleAlert } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import DateRangePicker from '@/components/time-off/date-range-picker';
import type { DateRange } from '@/components/time-off/date-range-picker';
import {
    DayPortionToggle,
    HoursStepper,
} from '@/components/time-off/day-portion-picker';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { useTimeOffLabels } from '@/hooks/use-time-off-labels';
import { eachDay } from '@/lib/calendar';
import { SECTION_CARD_CLASSES } from '@/lib/dashboard';
import {
    countWeekdays,
    findBalanceShortfall,
    PART_OF_DAY_MAX_HOURS,
} from '@/lib/time-off';
import type { BalanceShortfall } from '@/lib/time-off';
import { cn } from '@/lib/utils';
import { store as storeRoute } from '@/routes/timeOff';
import type { BookedDay, TimeOffBalances } from '@/types/time-off';

type Props = {
    readonly organization: string;
    readonly today: string;
    readonly balances: TimeOffBalances | null;
    readonly expectedDaySeconds: number;
    readonly maxPeriodDays: number;
    readonly bookedDays: readonly BookedDay[];
};

function DangerAlert({
    title,
    messages,
    testId,
}: {
    readonly title: string;
    readonly messages: readonly string[];
    readonly testId: string;
}) {
    return (
        <div
            role="alert"
            data-test={testId}
            className="flex items-start gap-3 rounded-2xl bg-danger-50 px-3 py-2.5 text-sm text-danger-700 dark:bg-danger-500/14 dark:text-danger-300"
        >
            <CircleAlert
                className="mt-0.5 size-4 shrink-0"
                aria-hidden="true"
            />
            <div className="grid gap-0.5">
                <p className="font-semibold">{title}</p>
                {messages.map((message) => (
                    <p key={message}>{message}</p>
                ))}
            </div>
        </div>
    );
}

type TimeOffLabels = ReturnType<typeof useTimeOffLabels>;

/**
 * The balance problem with the current pick. With no days picked yet, an
 * empty balance for this year is still reported so the card warns up front.
 */
function shortfallFor(
    balances: TimeOffBalances | null,
    dates: readonly string[],
    hours: number | null,
    expectedDaySeconds: number,
    thisYear: string,
): BalanceShortfall | null {
    if (balances === null) {
        return null;
    }

    if (dates.length > 0) {
        return findBalanceShortfall(
            dates,
            hours,
            expectedDaySeconds,
            balances.available,
        );
    }

    return balances.available[thisYear] === 0
        ? { year: thisYear, available: 0, requested: 0 }
        : null;
}

function problemsFor(
    t: TFunction,
    labels: TimeOffLabels,
    {
        dates,
        weekdays,
        isPartOfDay,
        maxPeriodDays,
        tooManyDays,
        alreadyBooked,
        errors,
    }: {
        readonly dates: readonly string[];
        readonly weekdays: number;
        readonly isPartOfDay: boolean;
        readonly maxPeriodDays: number;
        readonly tooManyDays: boolean;
        readonly alreadyBooked: readonly string[];
        readonly errors: Readonly<Record<string, string>>;
    },
): string[] {
    const problems: string[] = [];

    if (dates.length > 0 && weekdays === 0) {
        problems.push(
            isPartOfDay
                ? t('Pick a weekday.')
                : t('Pick at least one weekday.'),
        );
    }

    if (tooManyDays) {
        problems.push(t('Pick {{max}} days or fewer.', { max: maxPeriodDays }));
    }

    if (alreadyBooked.length > 0) {
        problems.push(
            t('You already asked for {{period}}.', {
                period: labels
                    .period({
                        date: alreadyBooked[0],
                        endDate: alreadyBooked[0],
                    })
                    .replace(/\.$/, ''),
            }),
        );
    }

    for (const [key, message] of Object.entries(errors)) {
        if (key === 'dates' || key.startsWith('dates.') || key === 'hours') {
            problems.push(message);
        }
    }

    return problems;
}

function shortfallMessageFor(
    t: TFunction,
    labels: TimeOffLabels,
    shortfall: BalanceShortfall,
    isPartOfDay: boolean,
): string {
    if (shortfall.available === 0) {
        return t(
            "You've used all your time off for {{year}}. It resets on 1 Jan.",
            { year: shortfall.year },
        );
    }

    const values = {
        available: labels.hours(shortfall.available),
        requested: labels.hours(shortfall.requested),
    };

    if (isPartOfDay) {
        return t(
            'You have {{available}} available and this asks for {{requested}}. Pick fewer hours.',
            values,
        );
    }

    return t(
        'You have {{available}} available and this asks for {{requested}}. Pick fewer days, or switch to Part of day.',
        values,
    );
}

function submitLabel(
    t: TFunction,
    labels: TimeOffLabels,
    {
        shortfall,
        dates,
        hours,
        weekdays,
        isPartOfDay,
        expectedDaySeconds,
    }: {
        readonly shortfall: BalanceShortfall | null;
        readonly dates: readonly string[];
        readonly hours: number | null;
        readonly weekdays: number;
        readonly isPartOfDay: boolean;
        readonly expectedDaySeconds: number;
    },
): string {
    if (shortfall !== null) {
        return shortfall.available === 0
            ? t('No time off left')
            : t('Not enough time off');
    }

    if (dates.length === 0 || weekdays === 0) {
        return t('Pick a day');
    }

    if (isPartOfDay && hours !== null) {
        return t('Request {{hours}} on {{day}}', {
            hours: labels.hours(hours * 3600),
            day: labels.period({ date: dates[0], endDate: dates[0] }),
        });
    }

    return t('Request {{count}} days · {{hours}}', {
        count: weekdays,
        hours: labels.hours(weekdays * expectedDaySeconds),
    });
}

export default function RequestTimeOffCard({
    organization,
    today,
    balances,
    expectedDaySeconds,
    maxPeriodDays,
    bookedDays,
}: Props) {
    const { t } = useTranslation();
    const labels = useTimeOffLabels();
    const [range, setRange] = useState<DateRange>({ start: null, end: null });
    const { data, setData, post, processing, errors, clearErrors, transform } =
        useForm<{
            dates: string[];
            hours: number | null;
        }>({ dates: [], hours: null });

    transform((form) => ({
        dates: form.dates,
        hours: form.dates.length === 1 ? form.hours : null,
    }));

    const isPartOfDay = data.hours !== null;
    const weekdays = countWeekdays(data.dates);
    const bookedDates = new Set(bookedDays.map((day) => day.date));
    const alreadyBooked = data.dates.filter((date) => bookedDates.has(date));
    const thisYear = today.slice(0, 4);
    const shortfall = shortfallFor(
        balances,
        data.dates,
        data.hours,
        expectedDaySeconds,
        thisYear,
    );
    const tooManyDays = data.dates.length > maxPeriodDays;

    const problems = problemsFor(t, labels, {
        dates: data.dates,
        weekdays,
        isPartOfDay,
        maxPeriodDays,
        tooManyDays,
        alreadyBooked,
        errors,
    });

    const shortfallMessage =
        shortfall === null
            ? null
            : shortfallMessageFor(t, labels, shortfall, isPartOfDay);

    const changeRange = (next: DateRange) => {
        clearErrors();
        setRange(next);
        setData(
            'dates',
            next.start === null
                ? []
                : eachDay(next.start, next.end ?? next.start),
        );
    };

    const changePortion = (hours: number | null) => {
        clearErrors();

        if (hours !== null && range.start !== null) {
            const day = range.start;

            setRange({ start: day, end: day });
            setData({ dates: [day], hours });

            return;
        }

        setData('hours', hours);
    };

    const submit = () => {
        post(storeRoute.url({ organization }), {
            preserveScroll: true,
            onSuccess: () => {
                setData('dates', []);
                setRange({ start: null, end: null });
            },
        });
    };

    const label = submitLabel(t, labels, {
        shortfall,
        dates: data.dates,
        hours: data.hours,
        weekdays,
        isPartOfDay,
        expectedDaySeconds,
    });

    const canSubmit =
        !processing &&
        data.dates.length > 0 &&
        weekdays > 0 &&
        !tooManyDays &&
        alreadyBooked.length === 0 &&
        shortfall === null;

    return (
        <Card className={cn(SECTION_CARD_CLASSES, 'gap-5')}>
            <h2 className="text-base font-semibold text-foreground">
                {t('Request time off')}
            </h2>

            <DayPortionToggle
                hours={data.hours}
                maxHours={PART_OF_DAY_MAX_HOURS}
                onChange={changePortion}
            />

            <DateRangePicker
                range={range}
                today={today}
                mode={isPartOfDay ? 'single' : 'range'}
                booked={bookedDays}
                onChange={changeRange}
            />

            {data.hours !== null && (
                <HoursStepper
                    hours={data.hours}
                    maxHours={PART_OF_DAY_MAX_HOURS}
                    onChange={(hours) => {
                        clearErrors();
                        setData('hours', hours);
                    }}
                />
            )}

            {problems.length > 0 && (
                <DangerAlert
                    testId="time-off-problems"
                    title={t('Fix this before sending')}
                    messages={problems}
                />
            )}

            {shortfall !== null && shortfallMessage !== null && (
                <DangerAlert
                    testId="time-off-shortfall"
                    title={
                        shortfall.available === 0
                            ? t('No time off left')
                            : t('Not enough time off')
                    }
                    messages={[shortfallMessage]}
                />
            )}

            <Button
                type="button"
                onClick={submit}
                disabled={!canSubmit}
                data-test="time-off-submit"
                className="w-full"
            >
                {label}
            </Button>
        </Card>
    );
}

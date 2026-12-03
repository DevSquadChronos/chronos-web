import { useTranslation } from 'react-i18next';
import TimelineBar from '@/components/dashboard/user/timeline-bar';
import UserAvatar from '@/components/user-avatar';
import { useFormat } from '@/lib/format';
import { formatTime, timeFormatFor } from '@/lib/time-entries';
import type { TimeFormat } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type { TodayRow as TodayRowData } from '@/types/reports';
import type { UserDashboardTimelineDay } from '@/types/user-dashboard';

type Props = {
    readonly row: Readonly<TodayRowData>;
};

type SummaryItem = {
    readonly labelKey: string;
    readonly value: string;
};

function summaryOf(
    row: Readonly<TodayRowData>,
    duration: (seconds: number) => string,
    timeFormat: TimeFormat,
): SummaryItem[] {
    if (row.status === 'not_started' || row.status === 'time_off') {
        return [];
    }

    return [
        {
            labelKey: 'Worked',
            value: duration(row.workedSeconds),
        },
        {
            labelKey: 'Started',
            value: formatTime(row.startedAt, row.timezone, timeFormat),
        },
        {
            labelKey: 'Expected end',
            value: formatTime(row.expectedEndAt, row.timezone, timeFormat),
        },
        {
            labelKey: 'Left today',
            value: duration(row.leftSeconds),
        },
    ];
}

function dayOf(
    row: Readonly<TodayRowData>,
    ptoLabel: string,
): UserDashboardTimelineDay {
    return {
        date: row.date,
        startedAt: row.startedAt,
        finishedAt: null,
        trackedSeconds: row.workedSeconds,
        bands: row.bands.map((band, index) => ({
            id: index,
            startedAt: band.startedAt,
            endedAt: band.endedAt,
            isManuallyAdjusted: band.isManuallyAdjusted,
            isPto: band.isPto,
            label: band.isPto ? ptoLabel : band.label,
        })),
    };
}

export default function TodayRow({ row }: Props) {
    const { t } = useTranslation();
    const { duration, locale } = useFormat();
    const timeFormat = timeFormatFor(locale);
    const isLive = row.status === 'working' || row.status === 'paused';

    const stateLabel = (): string => {
        switch (row.status) {
            case 'working':
                return t('Working now');
            case 'paused':
                return t('On a pause since {{time}}', {
                    time: formatTime(row.pausedSince, row.timezone, timeFormat),
                });
            case 'not_started':
                return t('Not started');
            case 'time_off':
                return t('Time off today');
        }
    };

    const ptoLabel = t('PTO', { context: 'short' });
    const summary = summaryOf(row, duration, timeFormat).map((item) => ({
        label: t(item.labelKey),
        value: item.value,
    }));

    return (
        <li className="grid grid-cols-1 gap-3 border-t border-border py-4 first:border-t-0 @min-[640px]:grid-cols-[13.75rem_minmax(0,1fr)] @min-[640px]:items-center @min-[640px]:gap-6">
            <div className="flex min-w-0 items-center gap-3">
                <span className="relative inline-flex shrink-0">
                    <UserAvatar
                        user={{ name: row.name, avatar: row.avatar }}
                        size="lg"
                    />
                    {isLive ? (
                        <span
                            aria-hidden="true"
                            className={cn(
                                'absolute right-0 bottom-0 size-3 rounded-full ring-2 ring-card',
                                row.status === 'working'
                                    ? 'bg-success'
                                    : 'bg-muted-foreground',
                            )}
                        />
                    ) : null}
                </span>
                <div className="flex min-w-0 flex-col">
                    <span className="truncate text-sm font-semibold text-foreground">
                        {row.name}
                    </span>
                    <span className="truncate text-xs text-muted-foreground">
                        {stateLabel()}
                    </span>
                </div>
            </div>

            <TimelineBar
                day={dayOf(row, ptoLabel)}
                timezone={row.timezone}
                timeFormat={timeFormat}
                fullDay
                tickEveryHours={4}
                summary={summary}
                showLegend={false}
                compact
            />
        </li>
    );
}

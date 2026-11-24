import { useTranslation } from 'react-i18next';
import TimelineBar from '@/components/dashboard/user/timeline-bar';
import UserAvatar from '@/components/user-avatar';
import { useFormat } from '@/lib/format';
import { formatTime } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type { TodayRow as TodayRowData } from '@/types/reports';
import type { UserDashboardTimelineDay } from '@/types/user-dashboard';

const WINDOW = { from: 7 * 3600, to: 20 * 3600 } as const;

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
): SummaryItem[] {
    if (row.status === 'not_started' || row.status === 'time_off') {
        return [];
    }

    return [
        {
            labelKey: 'reports.today.columns.worked',
            value: duration(row.workedSeconds),
        },
        {
            labelKey: 'reports.today.columns.started',
            value: formatTime(row.startedAt, row.timezone, '24h'),
        },
        {
            labelKey: 'reports.today.columns.expectedEnd',
            value: formatTime(row.expectedEndAt, row.timezone, '24h'),
        },
        {
            labelKey: 'reports.today.columns.leftToday',
            value: duration(row.leftSeconds),
        },
    ];
}

function dayOf(
    row: Readonly<TodayRowData>,
    ptoLabel: string,
): UserDashboardTimelineDay {
    const bands = row.status === 'time_off' ? [] : row.bands;

    return {
        date: row.date,
        startedAt: row.startedAt,
        finishedAt: null,
        trackedSeconds: row.workedSeconds,
        bands: bands.map((band, index) => ({
            id: index,
            startedAt: band.startedAt,
            endedAt: band.endedAt,
            isManuallyAdjusted: band.isPto,
            label: band.isPto ? ptoLabel : band.label,
        })),
    };
}

export default function TodayRow({ row }: Props) {
    const { t } = useTranslation();
    const { duration } = useFormat();
    const isLive = row.status === 'working' || row.status === 'paused';

    const stateLabel = (): string => {
        switch (row.status) {
            case 'working':
                return t('reports.today.status.working');
            case 'paused':
                return t('reports.today.status.paused', {
                    time: formatTime(row.pausedSince, row.timezone, '24h'),
                });
            case 'not_started':
                return t('reports.today.status.notStarted');
            case 'time_off':
                return t('reports.today.status.timeOff');
        }
    };

    const ptoLabel = t('reports.heatmap.ptoShort');
    const summary = summaryOf(row, duration).map((item) => ({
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
                range={WINDOW}
                summary={summary}
                showLegend={false}
                compact
            />
        </li>
    );
}

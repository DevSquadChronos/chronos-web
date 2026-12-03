import TimelineBar from '@/components/dashboard/user/timeline-bar';
import UserAvatar from '@/components/user-avatar';
import { formatDashboardDuration } from '@/lib/dashboard';
import { EDIT_TIME_FORMAT, formatTime } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type { TodayRow as TodayRowData } from '@/types/reports';
import type { UserDashboardTimelineDay } from '@/types/user-dashboard';

type Props = {
    readonly row: Readonly<TodayRowData>;
};

type TodayRowStatus = TodayRowData['status'];

const STATUS_LABELS: Record<
    TodayRowStatus,
    (row: Readonly<TodayRowData>) => string
> = {
    working: () => 'Working now',
    paused: (row) =>
        `On a pause since ${formatTime(row.pausedSince, row.timezone, EDIT_TIME_FORMAT)}`,
    not_started: () => 'Not started',
    time_off: () => 'Time off today',
};

const stateLabel = (row: Readonly<TodayRowData>): string =>
    STATUS_LABELS[row.status](row);
function summaryOf(row: Readonly<TodayRowData>) {
    if (row.status === 'not_started' || row.status === 'time_off') {
        return [];
    }

    return [
        { label: 'Worked', value: formatDashboardDuration(row.workedSeconds) },
        {
            label: 'Started',
            value: formatTime(row.startedAt, row.timezone, EDIT_TIME_FORMAT),
        },
        {
            label: 'Expected end',
            value: formatTime(
                row.expectedEndAt,
                row.timezone,
                EDIT_TIME_FORMAT,
            ),
        },
        {
            label: 'Left today',
            value: formatDashboardDuration(row.leftSeconds),
        },
    ];
}

function dayOf(row: Readonly<TodayRowData>): UserDashboardTimelineDay {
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
            label: band.label,
        })),
    };
}

export default function TodayRow({ row }: Props) {
    const isLive = row.status === 'working' || row.status === 'paused';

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
                        {stateLabel(row)}
                    </span>
                </div>
            </div>

            <TimelineBar
                day={dayOf(row)}
                timezone={row.timezone}
                timeFormat={EDIT_TIME_FORMAT}
                fullDay
                tickEveryHours={4}
                summary={summaryOf(row)}
                showLegend={false}
                compact
            />
        </li>
    );
}

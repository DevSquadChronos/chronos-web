import { usePage } from '@inertiajs/react';
import DayTimeline from '@/components/time/day-timeline';
import { formatClock, formatDayLabel } from '@/lib/time-entries';
import type { UserDashboardTimeline } from '@/types/user-dashboard';

type PageProps = {
    timeline?: UserDashboardTimeline;
};

type Props = {
    readonly timezone: string;
};

function readout(
    startedAt: string | null,
    finishedAt: string | null,
    timezone: string,
): string {
    if (startedAt === null) {
        return 'No time tracked';
    }

    return `${formatClock(startedAt, timezone)} – ${formatClock(finishedAt, timezone)}`;
}

export function TimelineReadout({ timezone }: Props) {
    const { timeline } = usePage<PageProps>().props;

    if (timeline?.days.length !== 1) {
        return null;
    }

    const [day] = timeline.days;

    return (
        <span className="text-sm text-slate-700 tabular-nums dark:text-slate-300">
            {readout(day.startedAt, day.finishedAt, timezone)}
        </span>
    );
}

export default function TimelineSection({ timezone }: Props) {
    const { timeline } = usePage<PageProps>().props;

    if (timeline === undefined) {
        return null;
    }

    const isMultiDay = timeline.days.length > 1;

    return (
        <div className="flex flex-col divide-y divide-slate-200 dark:divide-slate-700">
            {timeline.days.map((day, position) => (
                <div key={day.date} className="flex flex-col pt-3 first:pt-0">
                    {isMultiDay ? (
                        <div className="flex items-center justify-between gap-4 text-sm">
                            <span className="font-medium text-foreground">
                                {formatDayLabel(day.date, timezone)}
                            </span>
                            <span className="text-slate-600 dark:text-slate-300">
                                {readout(
                                    day.startedAt,
                                    day.finishedAt,
                                    timezone,
                                )}
                            </span>
                        </div>
                    ) : null}

                    <DayTimeline
                        entries={day.bands}
                        date={day.date}
                        timezone={timezone}
                        showLegend={position === timeline.days.length - 1}
                    />
                </div>
            ))}
        </div>
    );
}

import { usePage } from '@inertiajs/react';
import { Clock } from 'lucide-react';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import TimelineBar from '@/components/dashboard/user/timeline-bar';
import { FEATURED_SURFACE_CLASSES } from '@/lib/dashboard';
import { EDIT_TIME_FORMAT, formatTimeOfDay } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type { UserDashboardTimeline } from '@/types/user-dashboard';

type PageProps = {
    timeline?: UserDashboardTimeline;
};

type Props = {
    readonly timezone: string;
    readonly launchUrl: string;
};

export function TimelineReadout({
    timezone,
}: Readonly<Pick<Props, 'timezone'>>) {
    const { timeline } = usePage<PageProps>().props;
    const day = timeline?.days[0];

    if (day === undefined) {
        return null;
    }

    return (
        <p className="tabular-nums">
            {day.startedAt === null || day.finishedAt === null
                ? 'No time tracked'
                : `${formatTimeOfDay(day.startedAt, timezone)} – ${formatTimeOfDay(day.finishedAt, timezone)}`}
        </p>
    );
}

export default function TimelineSection({ timezone, launchUrl }: Props) {
    const { timeline } = usePage<PageProps>().props;
    const day = timeline?.days[0];

    if (day === undefined) {
        return null;
    }

    if (day.bands.length === 0) {
        return (
            <SectionEmptyState
                icon={Clock}
                title="No time tracked"
                body="Start the tracker and your activity shows up here."
                action={
                    <a
                        href={launchUrl}
                        className={cn(
                            FEATURED_SURFACE_CLASSES,
                            'inline-flex h-8 items-center rounded-full px-3 text-[13px]/[18px] font-semibold text-white focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                        )}
                    >
                        Open Tracker
                    </a>
                }
            />
        );
    }

    return (
        <TimelineBar
            day={day}
            timezone={timezone}
            timeFormat={EDIT_TIME_FORMAT}
            fullDay
        />
    );
}

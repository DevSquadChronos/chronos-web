import { usePage } from '@inertiajs/react';
import { Camera } from 'lucide-react';
import ScreencastCard from '@/components/dashboard/screencast-card';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import { formatClock } from '@/lib/time-entries';
import type { UserDashboardRecentScreencasts } from '@/types/user-dashboard';

type PageProps = {
    recentScreencasts: UserDashboardRecentScreencasts;
};

type Props = {
    readonly href: string;
    readonly viewerName: string;
    readonly timezone: string;
};

export default function RecentScreencastsSection({
    href,
    viewerName,
    timezone,
}: Props) {
    const { recentScreencasts } = usePage<PageProps>().props;

    if (recentScreencasts.data.length === 0) {
        return (
            <SectionEmptyState
                icon={Camera}
                title="No screencasts in this period"
            />
        );
    }

    return (
        <div className="grid grid-cols-[repeat(auto-fill,minmax(160px,1fr))] gap-4">
            {recentScreencasts.data.map((capture) => {
                const time = formatClock(capture.capturedAt, timezone);

                return (
                    <ScreencastCard
                        key={capture.id}
                        href={href}
                        thumbnailUrl={capture.thumbnailUrl}
                        alt={`Screencast at ${time}`}
                    >
                        <div className="flex flex-col">
                            <span className="text-sm font-semibold text-foreground tabular-nums">
                                {time}
                            </span>
                            <span className="truncate text-xs text-muted-foreground">
                                {viewerName}
                            </span>
                        </div>
                    </ScreencastCard>
                );
            })}
        </div>
    );
}

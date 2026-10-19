import { usePage } from '@inertiajs/react';
import { Camera, Keyboard, Mouse } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import ScreencastCard from '@/components/dashboard/screencast-card';
import SectionEmptyState from '@/components/dashboard/section-empty-state';
import UserAvatar from '@/components/user-avatar';
import { formatClock } from '@/lib/time-entries';
import type { TeamDashboardRecentScreencasts } from '@/types/dashboard';

type PageProps = {
    recentScreencasts: TeamDashboardRecentScreencasts;
};

type Props = {
    readonly hrefFor: (personId: number) => string;
    readonly timezone: string;
};

function ActivityBar({
    icon: Icon,
    label,
    percent,
}: {
    readonly icon: LucideIcon;
    readonly label: string;
    readonly percent: number | null;
}) {
    return (
        <>
            <Icon
                aria-label={`${label} ${percent ?? 0}%`}
                className="size-3.5 text-slate-400 dark:text-slate-500"
            />
            <span
                aria-hidden="true"
                className="h-1 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700"
            >
                <span
                    className="block h-full rounded-full bg-green-500 dark:bg-green-400"
                    style={{ width: `${percent ?? 0}%` }}
                />
            </span>
        </>
    );
}

export default function TeamScreencastsSection({ hrefFor, timezone }: Props) {
    const { recentScreencasts } = usePage<PageProps>().props;

    if (recentScreencasts.data.length === 0) {
        return (
            <SectionEmptyState
                icon={Camera}
                title="No screencasts"
                body="Nothing captured in this period"
            />
        );
    }

    return (
        <div className="grid grid-cols-[repeat(auto-fill,minmax(150px,1fr))] gap-4">
            {recentScreencasts.data.map((capture) => {
                const time = formatClock(capture.capturedAt, timezone);

                return (
                    <ScreencastCard
                        key={capture.id}
                        href={hrefFor(capture.person.id)}
                        thumbnailUrl={capture.thumbnailUrl}
                        alt={`${capture.person.name}, ${time}`}
                    >
                        <div className="flex min-w-0 items-center gap-2">
                            <UserAvatar user={capture.person} size="sm" />
                            <span className="min-w-0 flex-1 truncate text-sm font-medium text-foreground">
                                {capture.person.name}
                            </span>
                            <span className="text-sm font-semibold text-foreground tabular-nums">
                                {time}
                            </span>
                        </div>
                        <div className="grid grid-cols-[14px_minmax(0,1fr)_14px_minmax(0,1fr)] items-center gap-1.5">
                            <ActivityBar
                                icon={Keyboard}
                                label="Keyboard"
                                percent={capture.keyboardActivityPercent}
                            />
                            <ActivityBar
                                icon={Mouse}
                                label="Mouse"
                                percent={capture.mouseActivityPercent}
                            />
                        </div>
                    </ScreencastCard>
                );
            })}
        </div>
    );
}

import { Link, usePage } from '@inertiajs/react';
import { Camera, ImageOff } from 'lucide-react';
import SectionEmptyState from '@/components/dashboard/user/section-empty-state';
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
                    <Link
                        key={capture.id}
                        href={href}
                        className="group flex flex-col gap-2 rounded-lg focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:focus-visible:ring-indigo-400"
                    >
                        <div className="aspect-[16/10] overflow-hidden rounded-lg bg-slate-50 ring-1 ring-slate-200 ring-inset dark:bg-slate-800 dark:ring-slate-700">
                            {capture.thumbnailUrl === null ? (
                                <div className="flex size-full items-center justify-center text-slate-400 dark:text-slate-500">
                                    <ImageOff className="size-5" />
                                </div>
                            ) : (
                                <img
                                    src={capture.thumbnailUrl}
                                    alt={`Screencast at ${time}`}
                                    loading="lazy"
                                    className="size-full object-cover object-top-left transition-opacity group-hover:opacity-90"
                                />
                            )}
                        </div>
                        <div className="flex flex-col">
                            <span className="text-sm font-semibold text-foreground tabular-nums">
                                {time}
                            </span>
                            <span className="truncate text-xs text-muted-foreground">
                                {viewerName}
                            </span>
                        </div>
                    </Link>
                );
            })}
        </div>
    );
}

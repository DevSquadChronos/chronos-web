import { usePage } from '@inertiajs/react';
import { Clock } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { colorForProjectRank } from '@/lib/project-colors';
import { formatHours } from '@/lib/time-by-project';
import { cn } from '@/lib/utils';
import type { TimeByProjectPayload } from '@/types/dashboard';

type PageProps = {
    timeByProject: TimeByProjectPayload;
};

function TimeByProjectEmptyState() {
    return (
        <div className="flex flex-1 flex-col items-center justify-center gap-3 py-12 text-center">
            <div className="flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                <Clock className="size-6" />
            </div>

            <div>
                <p className="font-semibold">No hours tracked yet</p>
                <p className="text-sm text-muted-foreground">
                    Time shows up here as soon as someone runs the tracker.
                </p>
            </div>

            <Button variant="outline" size="sm">
                Open tracker
            </Button>
        </div>
    );
}

export default function TimeByProjectBars() {
    const { timeByProject } = usePage<PageProps>().props;

    if (timeByProject.length === 0) {
        return <TimeByProjectEmptyState />;
    }

    const maxHours = Math.max(...timeByProject.map((slice) => slice.hours));

    return (
        <div className="flex flex-1 flex-col gap-3">
            {timeByProject.map((slice, index) => (
                <div key={slice.key} className="flex flex-col gap-1">
                    <div className="flex items-start justify-between gap-4">
                        <p className="truncate text-sm font-medium">
                            {slice.label}
                        </p>
                        <p className="shrink-0 text-sm font-light text-slate-400">
                            {formatHours(slice.hours)}
                        </p>
                    </div>

                    <div
                        className="h-2 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-600"
                        aria-hidden="true"
                    >
                        <div
                            className={cn(
                                'h-full rounded-full',
                                colorForProjectRank(slice.key, index),
                            )}
                            style={{
                                width:
                                    maxHours > 0
                                        ? `${(slice.hours / maxHours) * 100}%`
                                        : '0%',
                            }}
                        />
                    </div>
                </div>
            ))}
        </div>
    );
}

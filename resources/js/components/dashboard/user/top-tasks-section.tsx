import { usePage } from '@inertiajs/react';
import { ListChecks } from 'lucide-react';
import SectionEmptyState from '@/components/dashboard/user/section-empty-state';
import { Badge } from '@/components/ui/badge';
import { formatDashboardDuration } from '@/lib/user-dashboard';
import type { UserDashboardTopTasks } from '@/types/user-dashboard';

type PageProps = {
    topTasks: UserDashboardTopTasks;
};

const BADGE_VARIANTS = [
    'primary',
    'emerald',
    'amber',
    'cyan',
    'orange',
] as const;

export default function TopTasksSection() {
    const { topTasks } = usePage<PageProps>().props;

    if (topTasks.tasks.length === 0) {
        return (
            <SectionEmptyState
                icon={ListChecks}
                title="No tracked tasks in this period"
            />
        );
    }

    const projectRanks = [
        ...new Set(topTasks.tasks.map((task) => task.projectId)),
    ];

    return (
        <ul className="flex flex-col">
            {topTasks.tasks.map((task) => (
                <li
                    key={task.key}
                    className="grid h-12 grid-cols-[minmax(0,1fr)_auto_64px] items-center gap-4 text-sm"
                >
                    <span className="truncate text-slate-700 dark:text-slate-300">
                        {task.title ?? 'No task'}
                    </span>
                    <Badge
                        variant={
                            BADGE_VARIANTS[
                                projectRanks.indexOf(task.projectId) %
                                    BADGE_VARIANTS.length
                            ]
                        }
                        className="max-w-40 truncate"
                    >
                        {task.projectName}
                    </Badge>
                    <span className="text-right font-semibold tabular-nums">
                        {formatDashboardDuration(task.seconds)}
                    </span>
                </li>
            ))}
        </ul>
    );
}

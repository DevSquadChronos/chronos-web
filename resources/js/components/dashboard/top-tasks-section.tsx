import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { NothingToShowYet } from '@/components/dashboard/section-empty-state';
import TruncatedText from '@/components/truncated-text';
import { useFormat } from '@/lib/format';
import type { DashboardTopTasks } from '@/types/dashboard';

type PageProps = {
    topTasks: DashboardTopTasks;
};

type Props = {
    readonly quietBody?: string;
};

export default function TopTasksSection({ quietBody }: Props) {
    const { t } = useTranslation();
    const { duration } = useFormat();
    const { topTasks } = usePage<PageProps>().props;

    if (topTasks.tasks.length === 0) {
        return <NothingToShowYet body={quietBody} />;
    }

    return (
        <ul className="flex flex-col">
            {topTasks.tasks.map((task) => (
                <li key={task.key} className="flex items-center gap-3 py-3">
                    <TruncatedText
                        text={task.title ?? t('dashboard.topTasks.noTask')}
                        className="min-w-0 flex-1 truncate text-sm font-semibold text-foreground"
                    />
                    <span className="inline-flex h-5 max-w-40 min-w-0 items-center gap-1.5 rounded-full bg-accent px-1.5 text-xs font-bold tracking-[0.08em] text-tekhelet uppercase dark:text-thistle">
                        <span
                            aria-hidden="true"
                            className="size-1.5 shrink-0 rounded-full bg-current"
                        />
                        <TruncatedText text={task.projectName} />
                    </span>
                    <span className="min-w-[7ch] text-right text-sm font-semibold text-foreground tabular-nums">
                        {duration(task.seconds)}
                    </span>
                </li>
            ))}
        </ul>
    );
}

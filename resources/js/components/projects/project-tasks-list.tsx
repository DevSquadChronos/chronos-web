import { MoreHorizontal, Pencil, Trash2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import TrackedTime from '@/components/projects/tracked-time';
import TruncatedText from '@/components/truncated-text';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { ProjectTask } from '@/types/tasks';

type Props = {
    readonly tasks: readonly ProjectTask[];
    readonly emptyMessage: string;
    readonly canManageTasks: boolean;
    readonly onEdit: (task: ProjectTask) => void;
    readonly onDelete: (task: ProjectTask) => void;
};

export default function ProjectTasksList({
    tasks,
    emptyMessage,
    canManageTasks,
    onEdit,
    onDelete,
}: Props) {
    const { t } = useTranslation();

    if (tasks.length === 0) {
        return (
            <p className="px-2 py-2.5 text-sm text-muted-foreground">
                {emptyMessage}
            </p>
        );
    }

    return (
        <ul className="divide-y divide-slate-100 dark:divide-slate-800">
            {tasks.map((task) => (
                <li
                    key={task.id}
                    className="flex items-center gap-2 px-2 py-2.5"
                >
                    <div className="min-w-0 flex-1">
                        <p className="min-w-0 text-sm font-medium">
                            <TruncatedText text={task.title} />
                        </p>
                        <TruncatedText
                            text={task.description ?? t('No description.')}
                            className="truncate text-sm text-muted-foreground"
                        />
                    </div>

                    <TrackedTime seconds={task.trackedSeconds} />

                    {canManageTasks && (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon-sm"
                                    className="shrink-0"
                                >
                                    <MoreHorizontal />
                                    <span className="sr-only">
                                        {t('Open actions for {{name}}', {
                                            name: task.title,
                                        })}
                                    </span>
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem onClick={() => onEdit(task)}>
                                    <Pencil />
                                    {t('Edit task')}
                                </DropdownMenuItem>
                                <DropdownMenuSeparator />
                                <DropdownMenuItem
                                    variant="destructive"
                                    onClick={() => onDelete(task)}
                                >
                                    <Trash2 />
                                    {t('Delete task')}
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                </li>
            ))}
        </ul>
    );
}

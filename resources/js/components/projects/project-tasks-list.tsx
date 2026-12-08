import { MoreHorizontal, Pencil, Trash2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import TruncatedText from '@/components/truncated-text';
import { Badge } from '@/components/ui/badge';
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
    readonly tasks: ProjectTask[];
    readonly canManageTasks: boolean;
    readonly onEdit: (task: ProjectTask) => void;
    readonly onDelete: (task: ProjectTask) => void;
};

export default function ProjectTasksList({
    tasks,
    canManageTasks,
    onEdit,
    onDelete,
}: Props) {
    const { t } = useTranslation();

    if (tasks.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                {t('No tasks yet.')}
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
                        <p className="flex min-w-0 items-center gap-2 text-sm font-medium">
                            <TruncatedText text={task.title} />
                            {task.jiraKey !== null && (
                                <Badge variant="primary" className="shrink-0">
                                    {t('Jira {{key}}', {
                                        key: task.jiraKey,
                                    })}
                                </Badge>
                            )}
                        </p>
                        <TruncatedText
                            text={task.description ?? t('No description.')}
                            className="truncate text-sm text-muted-foreground"
                        />
                    </div>

                    {task.storyPoints !== null && (
                        <Badge
                            variant="neutral"
                            className="shrink-0"
                            title={t('Story points (from Jira)')}
                        >
                            {t('{{points}} pts', {
                                points: task.storyPoints,
                            })}
                        </Badge>
                    )}

                    {canManageTasks && task.jiraKey === null && (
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

import { Pencil, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import UserAvatar from '@/components/user-avatar';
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
    if (tasks.length === 0) {
        return <p className="text-sm text-muted-foreground">No tasks yet.</p>;
    }

    return (
        <ul className="divide-y divide-border rounded-lg border border-border">
            {tasks.map((task) => (
                <li
                    key={task.id}
                    className="flex items-center gap-2 px-2 py-2.5"
                >
                    <div className="min-w-0 flex-1">
                        <p
                            className="truncate text-sm font-medium"
                            title={task.title}
                        >
                            {task.title}
                        </p>
                        <p
                            className="truncate text-sm text-muted-foreground"
                            title={task.description ?? undefined}
                        >
                            {task.description ?? 'No description.'}
                        </p>
                    </div>

                    {task.assignee ? (
                        <div className="flex shrink-0 items-center gap-2 pl-2">
                            <UserAvatar user={task.assignee} size="sm" />
                            <p className="max-w-32 truncate text-sm whitespace-nowrap text-muted-foreground">
                                {task.assignee.name}
                            </p>
                        </div>
                    ) : (
                        <p className="shrink-0 pl-2 text-sm whitespace-nowrap text-muted-foreground">
                            Unassigned
                        </p>
                    )}

                    {canManageTasks && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="shrink-0"
                            onClick={() => onEdit(task)}
                        >
                            <Pencil />
                            <span className="sr-only">
                                {`Edit ${task.title}`}
                            </span>
                        </Button>
                    )}

                    {canManageTasks && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="shrink-0"
                            onClick={() => onDelete(task)}
                        >
                            <Trash2 />
                            <span className="sr-only">
                                {`Delete ${task.title}`}
                            </span>
                        </Button>
                    )}
                </li>
            ))}
        </ul>
    );
}

import { MoreHorizontal, Pencil, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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

                    {task.assignees.length === 0 && (
                        <p className="shrink-0 pl-2 text-sm whitespace-nowrap text-muted-foreground">
                            Unassigned
                        </p>
                    )}

                    {task.assignees.length === 1 && (
                        <div className="flex shrink-0 items-center gap-2 pl-2">
                            <UserAvatar user={task.assignees[0]} size="sm" />
                            <p className="max-w-32 truncate text-sm whitespace-nowrap text-muted-foreground">
                                {task.assignees[0].name}
                            </p>
                        </div>
                    )}

                    {task.assignees.length > 1 && (
                        <p className="shrink-0 pl-2 text-sm whitespace-nowrap text-muted-foreground">
                            {`${task.assignees.length} assigned`}
                        </p>
                    )}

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
                                        {`Open actions for ${task.title}`}
                                    </span>
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem onClick={() => onEdit(task)}>
                                    <Pencil />
                                    Edit task
                                </DropdownMenuItem>
                                <DropdownMenuSeparator />
                                <DropdownMenuItem
                                    variant="destructive"
                                    onClick={() => onDelete(task)}
                                >
                                    <Trash2 />
                                    Delete task
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                </li>
            ))}
        </ul>
    );
}

import type { TaskTemplateTask } from '@/types/task-templates';

type Props = {
    readonly tasks: TaskTemplateTask[];
};

export default function TaskTemplateTasksList({ tasks }: Props) {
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
                </li>
            ))}
        </ul>
    );
}

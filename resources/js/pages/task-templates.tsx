import { Head } from '@inertiajs/react';
import type { Paginator } from '@/types/pagination';

type TaskTemplate = {
    id: number;
    name: string;
    description: string | null;
    taskCount: number;
    createdAt: string | null;
};

type Filters = {
    search: string | null;
    sort: 'asc' | 'desc' | null;
};

type Props = {
    readonly taskTemplates: Paginator<TaskTemplate>;
    readonly filters: Filters;
};

export default function TaskTemplates({ taskTemplates }: Props) {
    return (
        <>
            <Head title="Task Templates" />

            <div className="flex flex-col gap-6">
                <h1 className="text-2xl font-bold">Task Templates</h1>

                <ul className="flex flex-col gap-2">
                    {taskTemplates.data.map((taskTemplate) => (
                        <li key={taskTemplate.id}>
                            {taskTemplate.name} ({taskTemplate.taskCount})
                        </li>
                    ))}
                </ul>
            </div>
        </>
    );
}

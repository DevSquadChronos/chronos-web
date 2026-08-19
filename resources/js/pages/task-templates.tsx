import { Head } from '@inertiajs/react';
import TaskTemplatesTable from '@/components/task-templates/task-templates-table';
import type { Paginator } from '@/types/pagination';
import type {
    TaskTemplate,
    TaskTemplatesFilters,
} from '@/types/task-templates';

type Props = {
    readonly taskTemplates: Paginator<TaskTemplate>;
    readonly filters: TaskTemplatesFilters;
};

export default function TaskTemplates({ taskTemplates, filters }: Props) {
    return (
        <>
            <Head title="Task Templates" />

            <div>
                <h1 className="text-2xl font-bold">Task Templates</h1>
                <p className="mt-2 text-muted-foreground">
                    Reusable sets of tasks you can apply to any project.
                </p>
            </div>

            <TaskTemplatesTable
                taskTemplates={taskTemplates}
                filters={filters}
            />
        </>
    );
}

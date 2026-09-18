import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import CreateTaskTemplateDialog from '@/components/task-templates/create-task-template-dialog';
import TaskTemplatesTable from '@/components/task-templates/task-templates-table';
import { Button } from '@/components/ui/button';
import type { Organization } from '@/types';
import type { Paginator } from '@/types/pagination';
import type {
    TaskTemplate,
    TaskTemplatesFilters,
} from '@/types/task-templates';

type Props = {
    readonly taskTemplates: Paginator<TaskTemplate>;
    readonly filters: TaskTemplatesFilters;
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function TaskTemplates({ taskTemplates, filters }: Props) {
    const [createOpen, setCreateOpen] = useState(false);
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    return (
        <>
            <Head title="Task Templates" />

            <div className="flex flex-col gap-3 @min-[1024px]:flex-row @min-[1024px]:items-center @min-[1024px]:justify-between">
                <div>
                    <h1 className="text-2xl font-bold">Task Templates</h1>
                    <p className="mt-2 text-muted-foreground">
                        Reusable sets of tasks you can apply to any project.
                    </p>
                </div>

                <Button
                    onClick={() => setCreateOpen(true)}
                    className="w-full @min-[1024px]:w-fit"
                >
                    <Plus />
                    New template
                </Button>
            </div>

            {currentOrganization && (
                <TaskTemplatesTable
                    taskTemplates={taskTemplates}
                    filters={filters}
                    organization={{ slug: currentOrganization.slug }}
                />
            )}

            {currentOrganization && (
                <CreateTaskTemplateDialog
                    open={createOpen}
                    onOpenChange={setCreateOpen}
                    organization={{ slug: currentOrganization.slug }}
                />
            )}
        </>
    );
}

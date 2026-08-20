import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Pencil, SquareCheckBig } from 'lucide-react';
import { useState } from 'react';
import EditTaskTemplateDialog from '@/components/task-templates/edit-task-template-dialog';
import TaskTemplateTasksList from '@/components/task-templates/task-template-tasks-list';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { index as taskTemplatesIndex } from '@/routes/task-templates';
import type { Organization } from '@/types';
import type { TaskTemplate, TaskTemplateTask } from '@/types/task-templates';

type Props = {
    readonly taskTemplate: TaskTemplate;
    readonly tasks: TaskTemplateTask[];
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function TaskTemplateShow({ taskTemplate, tasks }: Props) {
    const [editOpen, setEditOpen] = useState(false);
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    return (
        <>
            <Head title={taskTemplate.name} />

            {currentOrganization && (
                <Link
                    href={taskTemplatesIndex.url({
                        organization: currentOrganization.slug,
                    })}
                    className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-3.5" />
                    Back to task templates
                </Link>
            )}

            <div className="flex items-start justify-between">
                <div>
                    <h1 className="text-2xl font-bold">{taskTemplate.name}</h1>
                    <p className="mt-0.5 text-muted-foreground">
                        {taskTemplate.description ?? 'No description.'}
                    </p>
                    <p className="mt-2 text-sm text-muted-foreground">
                        {taskTemplate.createdAt}
                    </p>
                </div>

                <Button variant="outline" onClick={() => setEditOpen(true)}>
                    <Pencil />
                    Edit
                </Button>
            </div>

            <Card>
                <CardHeader className="flex items-center gap-2">
                    <CardTitle className="flex items-center gap-2">
                        <SquareCheckBig className="size-4" />
                        Tasks
                    </CardTitle>
                </CardHeader>

                <CardContent>
                    <TaskTemplateTasksList tasks={tasks} />
                </CardContent>
            </Card>

            {currentOrganization && (
                <EditTaskTemplateDialog
                    key={taskTemplate.id}
                    open={editOpen}
                    onOpenChange={setEditOpen}
                    organization={{ slug: currentOrganization.slug }}
                    taskTemplate={taskTemplate}
                    tasks={tasks}
                />
            )}
        </>
    );
}

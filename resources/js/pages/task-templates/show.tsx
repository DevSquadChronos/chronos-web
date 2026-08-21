import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, SquareCheckBig } from 'lucide-react';
import TaskTemplateTasksList from '@/components/task-templates/task-template-tasks-list';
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

            <div>
                <h1 className="text-2xl font-bold">{taskTemplate.name}</h1>
                <p className="mt-0.5 text-muted-foreground">
                    {taskTemplate.description ?? 'No description.'}
                </p>
                <p className="mt-2 text-sm text-muted-foreground">
                    {taskTemplate.createdAt}
                </p>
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
        </>
    );
}

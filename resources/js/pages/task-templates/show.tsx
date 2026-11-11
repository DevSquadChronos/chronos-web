import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Pencil } from 'lucide-react';
import { useState } from 'react';
import EditTaskTemplateSheet from '@/components/task-templates/edit-task-template-sheet';
import TaskTemplateTasksList from '@/components/task-templates/task-template-tasks-list';
import TruncatedText from '@/components/truncated-text';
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

            <div className="flex items-start justify-between gap-4">
                <div className="min-w-0">
                    <h1 className="text-2xl font-bold">
                        <TruncatedText text={taskTemplate.name} />
                    </h1>
                    <p className="mt-0.5 text-muted-foreground">
                        <TruncatedText
                            text={taskTemplate.description ?? 'No description.'}
                            className="line-clamp-2 wrap-anywhere"
                        />
                    </p>
                    <p className="mt-2 text-sm text-muted-foreground">
                        {taskTemplate.createdAt}
                    </p>
                </div>

                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setEditOpen(true)}
                >
                    <Pencil />
                    Edit
                </Button>
            </div>

            <Card className="max-h-[32rem] gap-4">
                <CardHeader className="flex shrink-0 items-center gap-2">
                    <CardTitle className="text-lg">Tasks</CardTitle>
                </CardHeader>

                <CardContent className="min-h-0 flex-1 overflow-y-auto px-4">
                    <TaskTemplateTasksList tasks={tasks} />
                </CardContent>
            </Card>

            {currentOrganization && (
                <EditTaskTemplateSheet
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

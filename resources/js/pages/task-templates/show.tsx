import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Pencil } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import PageHeader from '@/components/page-header';
import EditTaskTemplateSheet from '@/components/task-templates/edit-task-template-sheet';
import TaskTemplateTasksList from '@/components/task-templates/task-template-tasks-list';
import TruncatedText from '@/components/truncated-text';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useFormat } from '@/lib/format';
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
    const { t } = useTranslation();
    const { date } = useFormat();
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
                    {t('taskTemplates.backToTemplates')}
                </Link>
            )}

            <PageHeader
                title={<TruncatedText text={taskTemplate.name} />}
                titleClassName="min-w-0 text-2xl font-bold tracking-normal"
                description={
                    <>
                        <TruncatedText
                            text={
                                taskTemplate.description ??
                                t('taskTemplates.noDescription')
                            }
                            className="line-clamp-2 wrap-anywhere"
                        />
                        <span className="mt-1 block text-xs font-normal">
                            {taskTemplate.createdAt === null
                                ? null
                                : date(taskTemplate.createdAt, {
                                      dateStyle: 'medium',
                                  })}
                        </span>
                    </>
                }
                actions={
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setEditOpen(true)}
                    >
                        <Pencil />
                        {t('common.edit')}
                    </Button>
                }
            />

            <Card className="max-h-[32rem] gap-4">
                <CardHeader className="flex shrink-0 items-center gap-2">
                    <CardTitle className="text-lg">
                        {t('taskTemplates.sections.tasks')}
                    </CardTitle>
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

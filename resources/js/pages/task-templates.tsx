import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import PageHeader from '@/components/page-header';
import CreateTaskTemplateSheet from '@/components/task-templates/create-task-template-sheet';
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
    const { t } = useTranslation();
    const [createOpen, setCreateOpen] = useState(false);
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    return (
        <>
            <Head title={t('Task Templates')} />

            <PageHeader
                title={t('Task Templates')}
                description={t(
                    'Reusable sets of tasks you can apply to any project.',
                )}
                actions={
                    <Button size="sm" onClick={() => setCreateOpen(true)}>
                        <Plus />
                        {t('New template')}
                    </Button>
                }
            />

            {currentOrganization && (
                <TaskTemplatesTable
                    taskTemplates={taskTemplates}
                    filters={filters}
                    organization={{ slug: currentOrganization.slug }}
                />
            )}

            {currentOrganization && (
                <CreateTaskTemplateSheet
                    open={createOpen}
                    onOpenChange={setCreateOpen}
                    organization={{ slug: currentOrganization.slug }}
                />
            )}
        </>
    );
}

import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import PageHeader from '@/components/page-header';
import ArchiveProjectDialog from '@/components/projects/archive-project-dialog';
import CreateProjectSheet from '@/components/projects/create-project-sheet';
import EditProjectSheet from '@/components/projects/edit-project-sheet';
import ProjectsEmptyState from '@/components/projects/projects-empty-state';
import ProjectsFilterBar from '@/components/projects/projects-filter-bar';
import ProjectsTable from '@/components/projects/projects-table';
import RestoreProjectDialog from '@/components/projects/restore-project-dialog';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useFormat } from '@/lib/format';
import { updateQuery } from '@/lib/query-string';
import type { Organization } from '@/types';
import type { PersonOption } from '@/types/members';
import type { Paginator } from '@/types/pagination';
import type {
    Project,
    ProjectCounts,
    ProjectsFilters,
    ProjectTab,
} from '@/types/projects';

const SEGMENT_TRIGGER_CLASSES =
    'h-8 flex-none rounded-lg px-3 py-0 text-[13px]/[13px] font-medium text-muted-foreground shadow-none hover:bg-transparent hover:text-foreground dark:text-muted-foreground dark:hover:text-foreground data-[state=active]:bg-segment data-[state=active]:font-semibold data-[state=active]:text-white data-[state=active]:shadow-none data-[state=active]:hover:text-white dark:data-[state=active]:bg-segment dark:data-[state=active]:text-white';

type Props = {
    readonly projects: Paginator<Project>;
    readonly filters: ProjectsFilters;
    readonly counts: ProjectCounts;
    readonly memberOptions: PersonOption[];
    readonly managerOptions: PersonOption[];
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function Projects({
    projects,
    filters,
    counts,
    memberOptions,
    managerOptions,
}: Props) {
    const { t } = useTranslation();
    const { number } = useFormat();
    const [createOpen, setCreateOpen] = useState(false);
    const [editOpen, setEditOpen] = useState(false);
    const [editing, setEditing] = useState<Project | null>(null);
    const [archiveOpen, setArchiveOpen] = useState(false);
    const [archiving, setArchiving] = useState<Project | null>(null);
    const [restoreOpen, setRestoreOpen] = useState(false);
    const [restoring, setRestoring] = useState<Project | null>(null);
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    function editProject(project: Project) {
        setEditing(project);
        setEditOpen(true);
    }

    function archiveProject(project: Project) {
        setArchiving(project);
        setArchiveOpen(true);
    }

    function restoreProject(project: Project) {
        setRestoring(project);
        setRestoreOpen(true);
    }

    function updateFilter(
        key: 'search' | 'members' | 'manager' | 'tab',
        value: string | string[] | null,
    ) {
        updateQuery({ [key]: value }, 'page', [
            'projects',
            'filters',
            'counts',
            'memberOptions',
            'managerOptions',
        ]);
    }

    const isEmptyOrganization = counts.all === 0;

    return (
        <>
            <Head title={t('projects.title')} />

            <PageHeader
                title={t('projects.title')}
                description={t('projects.summary', {
                    active: t('projects.activeCount', {
                        count: counts.active,
                        formatted: number(counts.active),
                    }),
                    archived: t('projects.archivedCount', {
                        count: counts.archived,
                        formatted: number(counts.archived),
                    }),
                })}
                actions={
                    <Button size="sm" onClick={() => setCreateOpen(true)}>
                        <Plus />
                        {t('projects.newProject')}
                    </Button>
                }
            />

            {isEmptyOrganization ? (
                <ProjectsEmptyState onCreate={() => setCreateOpen(true)} />
            ) : (
                currentOrganization && (
                    <Tabs
                        value={filters.tab}
                        onValueChange={(value) =>
                            updateFilter('tab', value as ProjectTab)
                        }
                        className="gap-5"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <TabsList className="h-[42px]! gap-0.5 overflow-hidden rounded-2xl border border-input bg-card p-1 dark:border-input dark:bg-card">
                                <TabsTrigger
                                    value="all"
                                    className={SEGMENT_TRIGGER_CLASSES}
                                >
                                    {t('common.all')}
                                </TabsTrigger>
                                <TabsTrigger
                                    value="active"
                                    className={SEGMENT_TRIGGER_CLASSES}
                                >
                                    {t('projects.tabs.active')}
                                </TabsTrigger>
                                <TabsTrigger
                                    value="archived"
                                    className={SEGMENT_TRIGGER_CLASSES}
                                >
                                    {t('projects.tabs.archived')}
                                </TabsTrigger>
                            </TabsList>

                            <ProjectsFilterBar
                                filters={filters}
                                memberOptions={memberOptions}
                                managerOptions={managerOptions}
                                onFilterChange={updateFilter}
                            />
                        </div>

                        <TabsContent value={filters.tab}>
                            <ProjectsTable
                                projects={projects}
                                filters={filters}
                                organization={{
                                    slug: currentOrganization.slug,
                                }}
                                onEdit={editProject}
                                onArchive={archiveProject}
                                onRestore={restoreProject}
                            />
                        </TabsContent>
                    </Tabs>
                )
            )}

            {currentOrganization && (
                <CreateProjectSheet
                    open={createOpen}
                    onOpenChange={setCreateOpen}
                    organization={{ slug: currentOrganization.slug }}
                />
            )}

            {currentOrganization && editing && (
                <EditProjectSheet
                    open={editOpen}
                    onOpenChange={setEditOpen}
                    organization={{ slug: currentOrganization.slug }}
                    project={editing}
                />
            )}

            {currentOrganization && archiving && (
                <ArchiveProjectDialog
                    open={archiveOpen}
                    onOpenChange={setArchiveOpen}
                    organization={{ slug: currentOrganization.slug }}
                    project={archiving}
                />
            )}

            {currentOrganization && restoring && (
                <RestoreProjectDialog
                    open={restoreOpen}
                    onOpenChange={setRestoreOpen}
                    organization={{ slug: currentOrganization.slug }}
                    project={restoring}
                />
            )}
        </>
    );
}

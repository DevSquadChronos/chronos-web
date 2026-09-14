import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import ArchiveProjectDialog from '@/components/projects/archive-project-dialog';
import CreateProjectDialog from '@/components/projects/create-project-dialog';
import EditProjectDialog from '@/components/projects/edit-project-dialog';
import ProjectsEmptyState from '@/components/projects/projects-empty-state';
import ProjectsFilterBar from '@/components/projects/projects-filter-bar';
import ProjectsTable from '@/components/projects/projects-table';
import RestoreProjectDialog from '@/components/projects/restore-project-dialog';
import TabCount from '@/components/tab-count';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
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

type Props = {
    readonly projects: Paginator<Project>;
    readonly filters: ProjectsFilters;
    readonly counts: ProjectCounts;
    readonly managerOptions: PersonOption[];
    readonly memberOptions: PersonOption[];
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function Projects({
    projects,
    filters,
    counts,
    managerOptions,
    memberOptions,
}: Props) {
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
        key: 'search' | 'manager' | 'members' | 'tab',
        value: string | string[] | null,
    ) {
        updateQuery({ [key]: value }, 'page', [
            'projects',
            'filters',
            'counts',
            'managerOptions',
            'memberOptions',
        ]);
    }

    const isEmptyOrganization = counts.all === 0;

    return (
        <>
            <Head title="Projects" />

            <div className="flex flex-col gap-3 @min-[1024px]:flex-row @min-[1024px]:items-center @min-[1024px]:justify-between">
                <div>
                    <h1 className="text-2xl font-bold">Projects</h1>
                    <p className="mt-2 text-muted-foreground">
                        {counts.active} active · {counts.archived} archived
                    </p>
                </div>

                <Button
                    onClick={() => setCreateOpen(true)}
                    className="w-full @min-[1024px]:w-fit"
                >
                    <Plus />
                    New project
                </Button>
            </div>

            {isEmptyOrganization ? (
                <ProjectsEmptyState onCreate={() => setCreateOpen(true)} />
            ) : (
                currentOrganization && (
                    <Tabs
                        value={filters.tab}
                        onValueChange={(value) =>
                            updateFilter('tab', value as ProjectTab)
                        }
                        className="gap-[18px]"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <TabsList>
                                <TabsTrigger value="all">
                                    All
                                    <TabCount count={counts.all} />
                                </TabsTrigger>
                                <TabsTrigger value="active">
                                    Active
                                    <TabCount count={counts.active} />
                                </TabsTrigger>
                                <TabsTrigger value="archived">
                                    Archived
                                    <TabCount count={counts.archived} />
                                </TabsTrigger>
                            </TabsList>

                            <ProjectsFilterBar
                                filters={filters}
                                managerOptions={managerOptions}
                                memberOptions={memberOptions}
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
                <CreateProjectDialog
                    open={createOpen}
                    onOpenChange={setCreateOpen}
                    organization={{ slug: currentOrganization.slug }}
                />
            )}

            {currentOrganization && editing && (
                <EditProjectDialog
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

import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import ArchiveProjectDialog from '@/components/projects/archive-project-dialog';
import CreateProjectDialog from '@/components/projects/create-project-dialog';
import EditProjectDialog from '@/components/projects/edit-project-dialog';
import ProjectsEmptyState from '@/components/projects/projects-empty-state';
import ProjectsTable from '@/components/projects/projects-table';
import RestoreProjectDialog from '@/components/projects/restore-project-dialog';
import TabCount from '@/components/tab-count';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import type { Organization } from '@/types';
import type { Paginator } from '@/types/pagination';
import type { Project, ProjectsFilters } from '@/types/projects';

type Props = {
    readonly activeProjects: Paginator<Project>;
    readonly activeFilters: ProjectsFilters;
    readonly archivedProjects: Paginator<Project>;
    readonly archivedFilters: ProjectsFilters;
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function Projects({
    activeProjects,
    activeFilters,
    archivedProjects,
    archivedFilters,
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

    const isEmptyOrganization =
        activeProjects.total + archivedProjects.total === 0 &&
        !activeFilters.search &&
        !archivedFilters.search;

    return (
        <>
            <Head title="Projects" />

            <div className="flex items-center justify-between">
                <div>
                    <h1 className="text-2xl font-bold">Projects</h1>
                    <p className="mt-2 text-muted-foreground">
                        Everything your organization tracks time against.
                    </p>
                </div>

                <Button onClick={() => setCreateOpen(true)}>
                    <Plus />
                    New project
                </Button>
            </div>

            {isEmptyOrganization ? (
                <ProjectsEmptyState onCreate={() => setCreateOpen(true)} />
            ) : (
                currentOrganization && (
                    <Tabs defaultValue="active">
                        <TabsList>
                            <TabsTrigger value="active">
                                Active
                                <TabCount count={activeProjects.total} />
                            </TabsTrigger>
                            <TabsTrigger value="archived">
                                Archived
                                <TabCount count={archivedProjects.total} />
                            </TabsTrigger>
                        </TabsList>

                        <TabsContent value="active">
                            <ProjectsTable
                                projects={activeProjects}
                                filters={activeFilters}
                                status="active"
                                organization={{
                                    slug: currentOrganization.slug,
                                }}
                                onEdit={editProject}
                                onArchive={archiveProject}
                                onRestore={restoreProject}
                            />
                        </TabsContent>

                        <TabsContent value="archived">
                            <ProjectsTable
                                projects={archivedProjects}
                                filters={archivedFilters}
                                status="archived"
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

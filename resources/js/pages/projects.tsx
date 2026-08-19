import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import ArchiveProjectDialog from '@/components/projects/archive-project-dialog';
import CreateProjectDialog from '@/components/projects/create-project-dialog';
import EditProjectDialog from '@/components/projects/edit-project-dialog';
import ProjectsTable from '@/components/projects/projects-table';
import { Button } from '@/components/ui/button';
import type { Organization } from '@/types';
import type { Paginator } from '@/types/pagination';
import type { Project, ProjectCounts, ProjectsFilters } from '@/types/projects';

type Props = {
    readonly projects: Paginator<Project>;
    readonly filters: ProjectsFilters;
    readonly counts: ProjectCounts;
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function Projects({ projects, filters, counts }: Props) {
    const [createOpen, setCreateOpen] = useState(false);
    const [editOpen, setEditOpen] = useState(false);
    const [editing, setEditing] = useState<Project | null>(null);
    const [archiveOpen, setArchiveOpen] = useState(false);
    const [archiving, setArchiving] = useState<Project | null>(null);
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

            {currentOrganization && (
                <ProjectsTable
                    projects={projects}
                    filters={filters}
                    counts={counts}
                    organization={{ slug: currentOrganization.slug }}
                    onCreate={() => setCreateOpen(true)}
                    onEdit={editProject}
                    onArchive={archiveProject}
                />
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
        </>
    );
}

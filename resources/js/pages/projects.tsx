import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import CreateProjectDialog from '@/components/projects/create-project-dialog';
import EditProjectDialog from '@/components/projects/edit-project-dialog';
import ProjectsTable from '@/components/projects/projects-table';
import { Button } from '@/components/ui/button';
import type { Organization } from '@/types';
import type { Paginator } from '@/types/pagination';
import type { Project, ProjectsFilters } from '@/types/projects';

type Props = {
    readonly projects: Paginator<Project>;
    readonly filters: ProjectsFilters;
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function Projects({ projects, filters }: Props) {
    const [createOpen, setCreateOpen] = useState(false);
    const [editOpen, setEditOpen] = useState(false);
    const [editing, setEditing] = useState<Project | null>(null);
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    function editProject(project: Project) {
        setEditing(project);
        setEditOpen(true);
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

            <ProjectsTable
                projects={projects}
                filters={filters}
                onCreate={() => setCreateOpen(true)}
                onEdit={editProject}
            />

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
        </>
    );
}

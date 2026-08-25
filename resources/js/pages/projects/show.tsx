import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Plus, Settings, SquareCheckBig, Users } from 'lucide-react';
import { useState } from 'react';
import PaginationFooter from '@/components/pagination-footer';
import AddProjectMembersDialog from '@/components/projects/add-project-members-dialog';
import AddTaskDialog from '@/components/projects/add-task-dialog';
import DeleteTaskDialog from '@/components/projects/delete-task-dialog';
import EditTaskDialog from '@/components/projects/edit-task-dialog';
import ProjectMembersList from '@/components/projects/project-members-list';
import ProjectTasksList from '@/components/projects/project-tasks-list';
import RemoveProjectMemberDialog from '@/components/projects/remove-project-member-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { index as projectsIndex } from '@/routes/projects';
import { edit as projectSettings } from '@/routes/projects/settings';
import type { Organization } from '@/types';
import type { Paginator } from '@/types/pagination';
import type { AvailableMember, Project, ProjectMember } from '@/types/projects';
import type { ProjectTask } from '@/types/tasks';

type Props = {
    readonly project: Project;
    readonly members: ProjectMember[];
    readonly tasks: Paginator<ProjectTask>;
    readonly availableMembers: Paginator<AvailableMember>;
    readonly availableSearch: string | null;
    readonly canAddMembers: boolean;
    readonly canManageTasks: boolean;
    readonly canManageIntegrations: boolean;
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function ProjectShow({
    project,
    members,
    tasks,
    availableMembers,
    availableSearch,
    canAddMembers,
    canManageTasks,
    canManageIntegrations,
}: Props) {
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );
    const [addMembersOpen, setAddMembersOpen] = useState(false);
    const [addTaskOpen, setAddTaskOpen] = useState(false);
    const [editingTask, setEditingTask] = useState<ProjectTask | null>(null);
    const [deletingTask, setDeletingTask] = useState<ProjectTask | null>(null);
    const [removeOpen, setRemoveOpen] = useState(false);
    const [removing, setRemoving] = useState<ProjectMember | null>(null);

    function removeMember(member: ProjectMember) {
        setRemoving(member);
        setRemoveOpen(true);
    }

    return (
        <>
            <Head title={project.name} />

            {currentOrganization && (
                <Link
                    href={projectsIndex.url({
                        organization: currentOrganization.slug,
                    })}
                    className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-3.5" />
                    Back to projects
                </Link>
            )}

            <div className="flex items-start justify-between gap-4">
                <div>
                    <div className="flex items-center gap-2">
                        <h1 className="text-2xl font-bold">{project.name}</h1>
                    </div>
                    <p className="mt-0.5 text-muted-foreground">
                        {project.description ?? 'No description.'}
                    </p>

                    <div className="mt-2">
                        {project.isArchived ? (
                            <Badge className="text-sm" variant="secondary">
                                Archived
                            </Badge>
                        ) : (
                            <Badge className="text-sm" variant="primary-soft">
                                Active
                            </Badge>
                        )}

                        <span className="ml-2 text-sm text-muted-foreground">
                            {project.createdAt}
                        </span>
                    </div>
                </div>

                {currentOrganization && canManageIntegrations && (
                    <Button asChild type="button" variant="secondary" size="sm">
                        <Link
                            href={projectSettings.url({
                                organization: currentOrganization.slug,
                                project: project.id,
                            })}
                        >
                            <Settings />
                            Settings
                        </Link>
                    </Button>
                )}
            </div>

            <div className="grid items-start gap-6 lg:grid-cols-8">
                <Card className="max-h-[32rem] lg:col-span-5">
                    <CardHeader className="flex shrink-0 items-center justify-between gap-2">
                        <CardTitle className="flex items-center gap-2">
                            <SquareCheckBig className="size-4" />
                            Tasks
                        </CardTitle>

                        {canManageTasks && (
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                onClick={() => setAddTaskOpen(true)}
                            >
                                <Plus />
                                Add task
                            </Button>
                        )}
                    </CardHeader>

                    <CardContent className="min-h-0 flex-1 overflow-y-auto px-4">
                        <ProjectTasksList
                            tasks={tasks.data}
                            canManageTasks={canManageTasks}
                            onEdit={setEditingTask}
                            onDelete={setDeletingTask}
                        />
                    </CardContent>

                    <PaginationFooter
                        paginator={tasks}
                        only={['tasks']}
                        className="mt-0 shrink-0 px-4"
                    />
                </Card>

                <Card className="lg:col-span-3">
                    <CardHeader className="flex items-center justify-between gap-2">
                        <CardTitle className="flex items-center gap-2">
                            <Users className="size-4" />
                            Members
                        </CardTitle>

                        {canAddMembers && (
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                onClick={() => setAddMembersOpen(true)}
                            >
                                <Plus />
                                Add members
                            </Button>
                        )}
                    </CardHeader>
                    <CardContent className="grid gap-6 px-2">
                        <div className="max-h-64 overflow-y-auto px-2">
                            <ProjectMembersList
                                members={members}
                                canRemove={canAddMembers}
                                onRemove={removeMember}
                            />
                        </div>
                    </CardContent>
                </Card>
            </div>

            {currentOrganization && (
                <>
                    <AddProjectMembersDialog
                        open={addMembersOpen}
                        onOpenChange={setAddMembersOpen}
                        organization={{ slug: currentOrganization.slug }}
                        project={{ id: project.id }}
                        availableMembers={availableMembers}
                        availableSearch={availableSearch}
                    />

                    <AddTaskDialog
                        open={addTaskOpen}
                        onOpenChange={setAddTaskOpen}
                        organization={{ slug: currentOrganization.slug }}
                        project={{ id: project.id }}
                        members={members}
                    />

                    {editingTask && (
                        <EditTaskDialog
                            key={editingTask.id}
                            open={editingTask !== null}
                            onOpenChange={(open) =>
                                !open && setEditingTask(null)
                            }
                            organization={{ slug: currentOrganization.slug }}
                            project={{ id: project.id }}
                            task={editingTask}
                            members={members}
                        />
                    )}

                    {deletingTask && (
                        <DeleteTaskDialog
                            key={deletingTask.id}
                            open={deletingTask !== null}
                            onOpenChange={(open) =>
                                !open && setDeletingTask(null)
                            }
                            organization={{ slug: currentOrganization.slug }}
                            project={{ id: project.id }}
                            task={deletingTask}
                        />
                    )}
                </>
            )}

            {currentOrganization && removing && (
                <RemoveProjectMemberDialog
                    open={removeOpen}
                    onOpenChange={setRemoveOpen}
                    organization={{ slug: currentOrganization.slug }}
                    project={{ id: project.id }}
                    member={removing}
                />
            )}
        </>
    );
}

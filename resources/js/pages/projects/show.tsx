import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Plus, Settings } from 'lucide-react';
import { useState } from 'react';
import AddProjectMembersSheet from '@/components/projects/add-project-members-sheet';
import AddTaskSheet from '@/components/projects/add-task-sheet';
import DeleteTaskDialog from '@/components/projects/delete-task-dialog';
import EditTaskSheet from '@/components/projects/edit-task-sheet';
import ProjectMembersList from '@/components/projects/project-members-list';
import ProjectTasksList from '@/components/projects/project-tasks-list';
import RemoveProjectMemberDialog from '@/components/projects/remove-project-member-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { index as projectsIndex } from '@/routes/projects';
import { edit as projectSettings } from '@/routes/projects/settings';
import type { Organization } from '@/types';
import type { Project, ProjectMember } from '@/types/projects';
import type { ProjectTask } from '@/types/tasks';

type Props = {
    readonly project: Project;
    readonly members: ProjectMember[];
    readonly tasks: ProjectTask[];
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
                <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                        <h1 className="text-2xl font-bold break-words">
                            {project.name}
                        </h1>
                        {project.isArchived ? (
                            <Badge className="text-sm" variant="neutral">
                                Archived
                            </Badge>
                        ) : (
                            <Badge className="text-sm" variant="green">
                                Active
                            </Badge>
                        )}
                    </div>
                    <p className="mt-0.5 text-muted-foreground">
                        {project.description ?? 'No description.'}
                    </p>
                </div>

                {currentOrganization && canManageIntegrations && (
                    <Button asChild type="button" variant="outline" size="sm">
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

            <div className="grid grid-cols-1 items-start gap-6 @min-[1024px]:grid-cols-8">
                <Card className="max-h-[32rem] gap-4 @min-[1024px]:col-span-5">
                    <CardHeader className="flex shrink-0 items-center justify-between gap-2">
                        <CardTitle className="text-lg">Tasks</CardTitle>

                        {canManageTasks && (
                            <Button
                                type="button"
                                variant="outline"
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
                            tasks={tasks}
                            canManageTasks={canManageTasks}
                            onEdit={setEditingTask}
                            onDelete={setDeletingTask}
                        />
                    </CardContent>
                </Card>

                <Card className="gap-4 @min-[1024px]:col-span-3">
                    <CardHeader className="flex shrink-0 items-center justify-between gap-2">
                        <CardTitle className="text-lg">Members</CardTitle>

                        {canAddMembers && (
                            <Button
                                type="button"
                                variant="outline"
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
                    <AddProjectMembersSheet
                        open={addMembersOpen}
                        onOpenChange={setAddMembersOpen}
                        organization={{ slug: currentOrganization.slug }}
                        project={{ id: project.id }}
                        availableSearch={availableSearch}
                    />

                    <AddTaskSheet
                        open={addTaskOpen}
                        onOpenChange={setAddTaskOpen}
                        organization={{ slug: currentOrganization.slug }}
                        project={{ id: project.id }}
                        members={members}
                    />

                    {editingTask && (
                        <EditTaskSheet
                            key={editingTask.id}
                            open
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
                            open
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

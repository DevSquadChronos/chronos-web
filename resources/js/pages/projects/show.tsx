import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import PageHeader from '@/components/page-header';
import AddProjectMembersSheet from '@/components/projects/add-project-members-sheet';
import AddTaskSheet from '@/components/projects/add-task-sheet';
import DeleteTaskDialog from '@/components/projects/delete-task-dialog';
import EditTaskSheet from '@/components/projects/edit-task-sheet';
import ProjectMembersList from '@/components/projects/project-members-list';
import ProjectTasksList from '@/components/projects/project-tasks-list';
import RemoveProjectMemberDialog from '@/components/projects/remove-project-member-dialog';
import TruncatedText from '@/components/truncated-text';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { index as projectsIndex } from '@/routes/projects';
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
}: Props) {
    const { t } = useTranslation();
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
                    {t('projects.backToProjects')}
                </Link>
            )}

            <PageHeader
                title={<TruncatedText text={project.name} />}
                titleClassName="min-w-0 text-2xl font-bold tracking-normal"
                description={
                    <TruncatedText
                        text={
                            project.description ?? t('projects.noDescription')
                        }
                        className="line-clamp-2 wrap-anywhere"
                    />
                }
                badges={
                    project.isArchived ? (
                        <Badge className="text-sm" variant="neutral">
                            {t('projects.status.archived')}
                        </Badge>
                    ) : (
                        <Badge className="text-sm" variant="green">
                            {t('projects.status.active')}
                        </Badge>
                    )
                }
            />

            <div className="grid grid-cols-1 items-start gap-6 @min-[1024px]:grid-cols-8">
                <Card className="max-h-[32rem] gap-4 @min-[1024px]:col-span-5">
                    <CardHeader className="flex shrink-0 items-center justify-between gap-2">
                        <CardTitle className="text-lg">
                            {t('projects.sections.tasks')}
                        </CardTitle>

                        {canManageTasks && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => setAddTaskOpen(true)}
                            >
                                <Plus />
                                {t('projects.addTask')}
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
                        <CardTitle className="text-lg">
                            {t('projects.sections.members')}
                        </CardTitle>

                        {canAddMembers && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => setAddMembersOpen(true)}
                            >
                                <Plus />
                                {t('projects.addMembers')}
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

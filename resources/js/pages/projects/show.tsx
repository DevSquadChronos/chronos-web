import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Plus, Search } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import PageHeader from '@/components/page-header';
import AddProjectMembersSheet from '@/components/projects/add-project-members-sheet';
import AddTaskSheet from '@/components/projects/add-task-sheet';
import ChronosTasksSection from '@/components/projects/chronos-tasks-section';
import DeleteTaskDialog from '@/components/projects/delete-task-dialog';
import EditTaskSheet from '@/components/projects/edit-task-sheet';
import JiraAutomationGuide from '@/components/projects/jira-automation-guide';
import {
    JiraSyncButton,
    JiraSyncLine,
} from '@/components/projects/jira-sync-controls';
import JiraTasksSection from '@/components/projects/jira-tasks-section';
import ProjectMembersList from '@/components/projects/project-members-list';
import RemoveProjectMemberDialog from '@/components/projects/remove-project-member-dialog';
import TruncatedText from '@/components/truncated-text';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import { visitProjectJiraTasks } from '@/lib/project-task-search';
import { index as projectsIndex } from '@/routes/projects';
import type { Organization } from '@/types';
import type { Paginator } from '@/types/pagination';
import type { Project, ProjectMember } from '@/types/projects';
import type {
    JiraTaskRow,
    ProjectJira,
    ProjectJiraAutomation,
    ProjectJiraSync,
    ProjectTask,
} from '@/types/tasks';

type Props = {
    readonly project: Project;
    readonly members: ProjectMember[];
    readonly chronosTasks: ProjectTask[];
    readonly jira: ProjectJira | null;
    readonly jiraSync: ProjectJiraSync | null;
    readonly jiraAutomation: ProjectJiraAutomation | null;
    readonly jiraTasks: Paginator<JiraTaskRow>;
    readonly jiraSearch: string | null;
    readonly availableSearch: string | null;
    readonly canAddMembers: boolean;
    readonly canManageTasks: boolean;
    readonly canSyncJira: boolean;
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function ProjectShow({
    project,
    members,
    chronosTasks,
    jira,
    jiraSync,
    jiraAutomation,
    jiraTasks,
    jiraSearch,
    availableSearch,
    canAddMembers,
    canManageTasks,
    canSyncJira,
}: Props) {
    const { t } = useTranslation();
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );
    const [search, setSearch] = useDebouncedValue(jiraSearch ?? '', (value) => {
        if (!jira?.isLinked || !currentOrganization) {
            return;
        }

        visitProjectJiraTasks(
            { organization: currentOrganization.slug, id: project.id },
            jira.selectedSprintId,
            value,
            ['jiraTasks', 'jiraSearch'],
        );
    });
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
                    {t('Back to projects')}
                </Link>
            )}

            <PageHeader
                title={<TruncatedText text={project.name} />}
                titleClassName="min-w-0 text-2xl font-bold tracking-normal"
                description={
                    <TruncatedText
                        text={project.description ?? t('No description.')}
                        className="line-clamp-2 wrap-anywhere"
                    />
                }
                badges={
                    project.isArchived ? (
                        <Badge className="text-sm" variant="neutral">
                            {t('Archived', { context: 'status' })}
                        </Badge>
                    ) : (
                        <Badge className="text-sm" variant="green">
                            {t('Active', { context: 'status' })}
                        </Badge>
                    )
                }
            />

            <div className="grid grid-cols-1 items-start gap-6 @min-[1024px]:grid-cols-8">
                <Card className="min-w-0 gap-4 @min-[1024px]:col-span-5">
                    <CardHeader className="flex shrink-0 items-center justify-between gap-2">
                        <CardTitle className="text-lg">{t('Tasks')}</CardTitle>

                        <div className="flex items-center gap-2">
                            {jiraAutomation !== null && (
                                <JiraAutomationGuide
                                    automation={jiraAutomation}
                                />
                            )}

                            {currentOrganization &&
                                jiraSync !== null &&
                                canSyncJira && (
                                    <JiraSyncButton
                                        organization={{
                                            slug: currentOrganization.slug,
                                        }}
                                        project={{ id: project.id }}
                                        syncStatus={jiraSync.syncStatus}
                                    />
                                )}

                            {canManageTasks && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setAddTaskOpen(true)}
                                >
                                    <Plus />
                                    {t('Add task')}
                                </Button>
                            )}
                        </div>
                    </CardHeader>

                    {jiraSync !== null && <JiraSyncLine jiraSync={jiraSync} />}

                    <div className="shrink-0 px-4">
                        <Input
                            size="sm"
                            icon={<Search />}
                            placeholder={t(
                                'Search by title or key (e.g. DTT-231)',
                            )}
                            aria-label={t('Search tasks')}
                            maxLength={100}
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                    </div>

                    <CardContent className="grid min-w-0 grid-cols-1 content-start gap-5 px-4">
                        <ChronosTasksSection
                            tasks={chronosTasks}
                            search={search}
                            canManageTasks={canManageTasks}
                            onEdit={setEditingTask}
                            onDelete={setDeletingTask}
                        />

                        {jira !== null && currentOrganization && (
                            <JiraTasksSection
                                jira={jira}
                                jiraTasks={jiraTasks}
                                search={search}
                                organization={{
                                    slug: currentOrganization.slug,
                                }}
                                project={{ id: project.id }}
                            />
                        )}
                    </CardContent>
                </Card>

                <Card className="gap-4 @min-[1024px]:col-span-3">
                    <CardHeader className="flex shrink-0 items-center justify-between gap-2">
                        <CardTitle className="text-lg">
                            {t('Members')}
                        </CardTitle>

                        {canAddMembers && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => setAddMembersOpen(true)}
                            >
                                <Plus />
                                {t('Add members')}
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

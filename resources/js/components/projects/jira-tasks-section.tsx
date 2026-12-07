import { InfiniteScroll } from '@inertiajs/react';
import type { TFunction } from 'i18next';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import JiraTaskRow from '@/components/projects/jira-task-row';
import ProjectTasksSection from '@/components/projects/project-tasks-section';
import { Badge } from '@/components/ui/badge';
import { Spinner } from '@/components/ui/spinner';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import {
    countListedJiraTasks,
    normalizeSearchQuery,
    visitProjectJiraTasks,
} from '@/lib/project-task-search';
import { cn } from '@/lib/utils';
import type { Paginator } from '@/types/pagination';
import type {
    JiraSprintGroup,
    JiraSprintState,
    JiraTaskRow as JiraTaskRowData,
    ProjectJira,
} from '@/types/tasks';

type Props = {
    readonly jira: ProjectJira;
    readonly jiraTasks: Paginator<JiraTaskRowData>;
    readonly search: string;
    readonly organization: { readonly slug: string };
    readonly project: { readonly id: number };
};

const ROW_HEIGHT_PX = 42;
const PAGE_SIZE = 50;
// The next page loads once the user is within this many rows of the end of what is loaded: half a page ahead.
const PREFETCH_ROWS = PAGE_SIZE / 2;

export default function JiraTasksSection({
    jira,
    jiraTasks,
    search,
    organization,
    project,
}: Props) {
    const { t } = useTranslation();
    const { sprints } = jira;
    const [pendingId, setPendingId] = useState<string | null>(null);
    const activeId = pendingId ?? jira.selectedSprintId;
    const activeSprint =
        sprints.find((sprint) => sprint.id === activeId) ?? sprints[0];

    function selectSprint(sprintId: string) {
        if (sprintId === activeId) {
            return;
        }

        visitProjectJiraTasks(
            { organization: organization.slug, id: project.id },
            sprintId,
            search,
            ['jira', 'jiraTasks', 'jiraSearch'],
            {
                onStart: () => setPendingId(sprintId),
                onFinish: () => setPendingId(null),
            },
        );
    }

    if (!jira.isLinked) {
        return (
            <ProjectTasksSection title={t('Jira tasks')} count={0}>
                <div className="rounded-lg border border-dashed border-border p-4 text-sm text-muted-foreground">
                    <p className="font-semibold text-foreground">
                        {t('This project is not linked to a Jira project yet.')}
                    </p>
                    <p>
                        {t(
                            'Link it in Settings → Integrations → Jira to see its sprints and tasks here.',
                        )}
                    </p>
                </div>
            </ProjectTasksSection>
        );
    }

    return (
        <ProjectTasksSection
            title={t('Jira tasks')}
            count={countListedJiraTasks(sprints)}
        >
            <Tabs
                value={activeId}
                onValueChange={selectSprint}
                className="min-w-0"
            >
                <TabsList
                    variant="line"
                    className="w-full overflow-y-hidden rounded-none border-b border-border p-0 pb-1.5"
                >
                    {sprints.map((sprint) => (
                        <TabsTrigger
                            key={sprint.id}
                            value={sprint.id}
                            className="h-auto flex-none flex-col items-start gap-0 rounded-none px-3 py-2"
                        >
                            <span className="flex items-center gap-1.5">
                                <span className="max-w-40 truncate">
                                    {sprint.name}
                                </span>
                                <Badge variant="neutral">
                                    {sprint.taskCount}
                                </Badge>
                            </span>
                            <span className="text-xs font-normal">
                                {sprintStateLabel(sprint.state, t)}
                            </span>
                        </TabsTrigger>
                    ))}
                </TabsList>

                <TabsContent
                    value={activeSprint.id}
                    className="mt-1 grid min-w-0 grid-cols-1 gap-2"
                >
                    <SprintPanel
                        sprint={activeSprint}
                        siteUrl={jira.siteUrl}
                        tasks={jiraTasks.data}
                        isLoading={pendingId !== null}
                        search={search}
                    />
                </TabsContent>
            </Tabs>
        </ProjectTasksSection>
    );
}

type SprintPanelProps = {
    readonly sprint: JiraSprintGroup;
    readonly siteUrl: string;
    readonly tasks: readonly JiraTaskRowData[];
    readonly isLoading: boolean;
    readonly search: string;
};

function sprintStateLabel(state: JiraSprintState, t: TFunction): string {
    switch (state) {
        case 'active':
            return t('Active', { context: 'sprint' });
        case 'future':
            return t('Future');
        case 'closed':
            return t('Closed');
        case 'backlog':
            return t('Not in any sprint');
        case 'epics':
            return t('Jira epics');
    }
}

function emptyMessageFor(sprint: JiraSprintGroup, t: TFunction): string {
    if (sprint.state === 'backlog') {
        return t('No tasks in the backlog.');
    }

    return sprint.state === 'epics'
        ? t('No epics.')
        : t('No tasks in this sprint.');
}

function SprintPanel({
    sprint,
    siteUrl,
    tasks,
    isLoading,
    search,
}: SprintPanelProps) {
    const { t } = useTranslation();
    const isSearching = normalizeSearchQuery(search) !== '';

    return tasks.length === 0 ? (
        <p className="px-2 py-2.5 text-sm text-muted-foreground">
            {isSearching
                ? t('No Jira tasks match your search in this sprint.')
                : emptyMessageFor(sprint, t)}
        </p>
    ) : (
        <div
            className={cn(
                'max-h-96 overflow-x-hidden overflow-y-auto pr-3',
                isLoading && 'opacity-60',
            )}
        >
            <InfiniteScroll
                data="jiraTasks"
                as="div"
                onlyNext
                preserveUrl
                buffer={PREFETCH_ROWS * ROW_HEIGHT_PX}
                loading={
                    <div className="flex justify-center py-3">
                        <Spinner />
                    </div>
                }
            >
                <ul className="divide-y divide-slate-100 dark:divide-slate-800">
                    {tasks.map((task) => (
                        <JiraTaskRow
                            key={task.id}
                            task={task}
                            siteUrl={siteUrl}
                            isMuted={sprint.state === 'closed'}
                        />
                    ))}
                </ul>
            </InfiniteScroll>
        </div>
    );
}

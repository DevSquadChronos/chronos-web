import type { VisitOptions } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { show } from '@/routes/projects';
import type { JiraSprintGroup, ProjectTask } from '@/types/tasks';

export function normalizeSearchQuery(query: string): string {
    return query.trim().toLowerCase();
}

export function filterChronosTasks(
    tasks: readonly ProjectTask[],
    query: string,
): readonly ProjectTask[] {
    const needle = normalizeSearchQuery(query);

    if (needle === '') {
        return tasks;
    }

    return tasks.filter(
        (task) =>
            task.title.toLowerCase().includes(needle) ||
            (task.description ?? '').toLowerCase().includes(needle),
    );
}

/**
 * Number of Jira tasks in the active, future and backlog groups. The closed
 * sprint and the epics are excluded and the count never depends on the search
 * text.
 */
export function countListedJiraTasks(
    sprints: readonly JiraSprintGroup[],
): number {
    return sprints.reduce(
        (total, sprint) =>
            sprint.state === 'closed' || sprint.state === 'epics'
                ? total
                : total + sprint.taskCount,
        0,
    );
}

/**
 * Reloads the Jira task list of a project page for a sprint tab and search text,
 * replacing the history entry and keeping the page state and scroll position.
 */
export function visitProjectJiraTasks(
    project: { readonly organization: string; readonly id: number },
    sprintId: string,
    search: string,
    only: readonly string[],
    options: VisitOptions = {},
): void {
    router.get(
        show.url({ organization: project.organization, project: project.id }),
        { jiraSprint: sprintId, jiraSearch: search.trim() || undefined },
        {
            only: [...only],
            reset: ['jiraTasks'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
            ...options,
        },
    );
}

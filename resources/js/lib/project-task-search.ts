import type { JiraSprintGroup, ProjectTask } from '@/types/tasks';

export function normalizeSearchQuery(query: string): string {
    return query.trim().toLowerCase();
}

export function filterChronosTasks(
    tasks: readonly ProjectTask[],
    query: string,
): ProjectTask[] {
    const needle = normalizeSearchQuery(query);

    if (needle === '') {
        return [...tasks];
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

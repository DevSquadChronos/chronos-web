import type { JiraSprintGroup } from '@/types/tasks';

function formatDay(instant: string, includeYear: boolean): string {
    return new Intl.DateTimeFormat('en-US', {
        month: 'short',
        day: 'numeric',
        ...(includeYear ? { year: 'numeric' } : {}),
    }).format(new Date(instant));
}

export function formatSprintDates(
    startedAt: string | null,
    endedAt: string | null,
): string | null {
    if (startedAt !== null && endedAt !== null) {
        const includeYear =
            new Date(startedAt).getFullYear() !==
            new Date(endedAt).getFullYear();

        return `${formatDay(startedAt, includeYear)} – ${formatDay(endedAt, includeYear)}`;
    }

    if (startedAt !== null) {
        return `Starts ${formatDay(startedAt, false)}`;
    }

    if (endedAt !== null) {
        return `Ends ${formatDay(endedAt, false)}`;
    }

    return null;
}

export function sprintProgressPercent(
    sprint: Pick<JiraSprintGroup, 'openCount' | 'doneCount'>,
): number {
    const total = sprint.openCount + sprint.doneCount;

    return total === 0 ? 0 : Math.round((sprint.doneCount / total) * 100);
}

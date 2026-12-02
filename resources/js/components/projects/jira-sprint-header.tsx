import { Clock } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { formatSprintDates, sprintProgressPercent } from '@/lib/jira-sprint';
import { formatDuration } from '@/lib/time-entries';
import type { JiraSprintGroup } from '@/types/tasks';

type Props = {
    readonly sprint: JiraSprintGroup;
};

const STATE_LABELS = {
    active: 'Active',
    future: 'Future',
    closed: 'Closed',
} as const;

const STATE_VARIANTS = {
    active: 'green',
    future: 'amber',
    closed: 'neutral',
} as const;

export default function JiraSprintHeader({ sprint }: Props) {
    if (sprint.state === 'backlog' || sprint.state === 'epics') {
        return (
            <div className="rounded-lg border border-border bg-muted/40 px-3.5 py-3">
                <div className="flex flex-wrap items-center justify-between gap-x-2.5 gap-y-1">
                    <h4 className="text-[15px] font-semibold">{sprint.name}</h4>
                    <span className="text-xs text-muted-foreground">
                        {sprint.state === 'epics'
                            ? 'Jira epics, not tied to a sprint'
                            : 'Not in any sprint'}
                    </span>
                </div>

                <SprintStats sprint={sprint} />
            </div>
        );
    }

    const percent = sprintProgressPercent(sprint);
    const dates = formatSprintDates(sprint.startedAt, sprint.endedAt);

    return (
        <div className="rounded-lg border border-border bg-muted/40 px-3.5 py-3">
            <div className="flex flex-wrap items-center justify-between gap-x-2.5 gap-y-1">
                <h4 className="flex min-w-0 items-center gap-2 text-[15px] font-semibold">
                    <span className="truncate">{sprint.name}</span>
                    <Badge
                        variant={STATE_VARIANTS[sprint.state]}
                        className="shrink-0"
                    >
                        {STATE_LABELS[sprint.state]}
                    </Badge>
                </h4>
                {dates !== null && (
                    <span className="text-xs text-muted-foreground">
                        {dates}
                    </span>
                )}
            </div>

            <div
                role="progressbar"
                aria-label="Sprint progress"
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={percent}
                className="mt-2.5 h-1.5 overflow-hidden rounded-full bg-secondary"
            >
                <span
                    className="block h-full rounded-full bg-success"
                    style={{ width: `${percent}%` }}
                />
            </div>

            <SprintStats sprint={sprint} percent={percent} />
        </div>
    );
}

type SprintStatsProps = {
    readonly sprint: JiraSprintGroup;
    readonly percent?: number;
};

function SprintStats({ sprint, percent }: SprintStatsProps) {
    return (
        <p className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
            <span>
                <b className="font-semibold text-foreground">
                    {sprint.openCount}
                </b>{' '}
                open
            </span>
            <span>
                <b className="font-semibold text-foreground">
                    {sprint.doneCount}
                </b>{' '}
                done
            </span>
            {percent !== undefined && (
                <span>
                    <b className="font-semibold text-foreground">{percent}%</b>{' '}
                    complete
                </span>
            )}
            <span
                className="inline-flex items-center gap-1"
                title="Time tracked in Chronos by all members"
            >
                <Clock aria-hidden="true" className="size-3" />
                <b className="font-semibold text-foreground">
                    {formatDuration(sprint.trackedSeconds)}
                </b>{' '}
                tracked
            </span>
        </p>
    );
}

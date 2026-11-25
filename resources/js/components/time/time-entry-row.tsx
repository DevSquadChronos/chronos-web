import { Link } from '@inertiajs/react';
import {
    ArrowDownIcon,
    ArrowUpIcon,
    ArrowUpRightIcon,
    CheckIcon,
    LockIcon,
    PencilIcon,
    Trash2Icon,
    XIcon,
} from 'lucide-react';
import type { ComponentProps } from 'react';
import ClockInput from '@/components/time/clock-input';
import EntryCombobox from '@/components/time/entry-combobox';
import TruncatedText from '@/components/truncated-text';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDashboardDuration } from '@/lib/dashboard';
import {
    EDIT_TIME_FORMAT,
    addMinutesToClock,
    clockMinutes,
    clockToInstant,
    formatTime,
} from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import { edit as editRoute } from '@/routes/time';
import type {
    CarriedOverRow,
    EditTimeProjectOption,
    EditTimeTaskOption,
    NotWorkingRow as GapRow,
    TimeEntryProject,
    TimeEntryRow as EntryRow,
    TimeEntryTask,
} from '@/types/time-entries';

export const INTERVAL_ERRORS_ID = 'interval-errors';

const CELL_CLASSES =
    'px-3 py-2.5 align-middle whitespace-nowrap first:pl-6 last:pr-6';

const ROW_CLASSES =
    'h-[60px] border-t border-divider text-[13px]/[18px] font-medium text-body first:border-t-0';

export function Cell({ className, ...props }: Readonly<ComponentProps<'td'>>) {
    return <td className={cn(CELL_CLASSES, className)} {...props} />;
}

function Row({ className, ...props }: Readonly<ComponentProps<'tr'>>) {
    return <tr className={cn(ROW_CLASSES, className)} {...props} />;
}

export type EntryDraft = {
    startedClock: string;
    endedClock: string;
    projectId: string | null;
    taskId: string | null;
    newTaskTitle: string | null;
    reason: string;
};

type ReadProps = {
    readonly entry: EntryRow;
    readonly timezone: string;
    readonly highlighted: boolean;
    readonly canEdit: boolean;
    readonly onEdit: () => void;
    readonly onDelete: () => void;
};

export function TimeEntryReadRow({
    entry,
    timezone,
    highlighted,
    canEdit,
    onEdit,
    onDelete,
}: ReadProps) {
    const isPto = entry.source === 'pto';
    const muted = entry.isRunning && 'text-muted-foreground';
    const startedLabel = formatTime(
        entry.startedAt,
        timezone,
        EDIT_TIME_FORMAT,
    );

    return (
        <Row
            data-entry-id={entry.id}
            data-adjusted={entry.isManuallyAdjusted || undefined}
            data-pto={isPto || undefined}
            className={cn(
                isPto
                    ? 'bg-timeline-pto/14'
                    : entry.isManuallyAdjusted && 'bg-timeline-adjusted/14',
                highlighted && 'ring-2 ring-ring ring-inset',
            )}
        >
            <Cell className={cn('text-right tabular-nums', muted)}>
                {startedLabel}
            </Cell>
            <Cell className={cn('text-right tabular-nums', muted)}>
                {entry.endedAt === null ? (
                    <Badge variant="neutral">Running</Badge>
                ) : (
                    formatTime(entry.endedAt, timezone, EDIT_TIME_FORMAT)
                )}
            </Cell>
            <Cell className={cn('text-right tabular-nums', muted)}>
                {formatDashboardDuration(entry.trackedSeconds)}
            </Cell>
            <Cell className={cn('max-w-56 truncate', muted)}>
                <TruncatedText text={entry.project?.name ?? 'PTO'} />
            </Cell>
            <Cell className={cn('max-w-56 truncate', muted)}>
                <TruncatedText text={entry.task?.title ?? '—'} />
            </Cell>
            <Cell className={cn(muted)}>
                {entry.reason ?? '—'}
                {entry.changedBy !== null && (
                    <span className="block text-xs text-muted-foreground">
                        Changed by {entry.changedBy.name}
                    </span>
                )}
            </Cell>
            <Cell>
                {!canEdit && <span className="text-muted-foreground">—</span>}
                {canEdit && isPto && (
                    <div className="flex items-center justify-end">
                        <span
                            role="img"
                            title="PTO is locked"
                            aria-label="PTO is locked"
                            className="inline-flex size-8 items-center justify-center text-muted-foreground"
                        >
                            <LockIcon className="size-4" />
                        </span>
                    </div>
                )}
                {canEdit && !isPto && (
                    <div className="flex items-center justify-end gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            data-entry-edit
                            onClick={onEdit}
                            disabled={entry.isRunning}
                            aria-label={`Edit the interval starting at ${startedLabel}`}
                            className="text-muted-foreground hover:text-foreground"
                        >
                            <PencilIcon className="size-4" />
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            onClick={onDelete}
                            disabled={entry.isRunning}
                            aria-label={`Remove the interval starting at ${startedLabel}`}
                            className="text-muted-foreground hover:text-danger-600 dark:hover:text-danger-400"
                        >
                            <Trash2Icon className="size-4" />
                        </Button>
                    </div>
                )}
            </Cell>
        </Row>
    );
}

export function NotWorkingReadRow({
    gap,
    timezone,
    canEdit,
    onEdit,
}: {
    readonly gap: GapRow;
    readonly timezone: string;
    readonly canEdit: boolean;
    readonly onEdit: () => void;
}) {
    const startedLabel = formatTime(gap.startedAt, timezone, EDIT_TIME_FORMAT);

    return (
        <Row
            data-not-working={gap.startedAt}
            className="font-normal text-muted-foreground/70"
        >
            <Cell className="text-right tabular-nums">{startedLabel}</Cell>
            <Cell className="text-right tabular-nums">
                {formatTime(gap.endedAt, timezone, EDIT_TIME_FORMAT)}
            </Cell>
            <Cell className="text-right tabular-nums">
                {formatDashboardDuration(gap.seconds)}
            </Cell>
            <Cell>Not working</Cell>
            <Cell>Not working</Cell>
            <Cell>—</Cell>
            <Cell>
                {canEdit && (
                    <div className="flex items-center justify-end gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            data-gap-edit
                            onClick={onEdit}
                            aria-label={`Add time in the not working gap starting at ${startedLabel}`}
                            className="text-muted-foreground hover:text-foreground"
                        >
                            <PencilIcon className="size-4" />
                        </Button>
                    </div>
                )}
            </Cell>
        </Row>
    );
}

export function CarriedOverReadRow({
    row,
    date,
    timezone,
    organization,
    memberId,
}: {
    readonly row: CarriedOverRow;
    readonly date: string;
    readonly timezone: string;
    readonly organization: string;
    readonly memberId: number | null;
}) {
    const dayStart = clockToInstant('00:00', date, timezone) ?? row.endedAt;
    const seconds = Math.max(
        0,
        (Date.parse(row.endedAt) - Date.parse(dayStart)) / 1000,
    );
    const previousLabel = new Date(
        `${row.previousDate}T00:00:00`,
    ).toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
    const href = editRoute.url(
        { organization },
        {
            query:
                memberId === null
                    ? { entry: row.id }
                    : { entry: row.id, member: memberId },
        },
    );

    return (
        <Row
            data-carried-over={row.id}
            className="text-muted-foreground italic"
        >
            <Cell className="text-right tabular-nums">
                {formatTime(dayStart, timezone, EDIT_TIME_FORMAT)}
            </Cell>
            <Cell className="text-right tabular-nums">
                {formatTime(row.endedAt, timezone, EDIT_TIME_FORMAT)}
            </Cell>
            <Cell className="text-right tabular-nums">
                {formatDashboardDuration(seconds)}
            </Cell>
            <Cell className="max-w-56 truncate">
                <TruncatedText text={row.label} />
            </Cell>
            <Cell>—</Cell>
            <Cell>—</Cell>
            <Cell>
                <div className="flex items-center justify-end gap-1">
                    <Link
                        href={href}
                        preserveScroll
                        aria-label={`Open ${previousLabel} where this interval started`}
                        title={`Open ${previousLabel}`}
                        className="inline-flex size-8 items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <ArrowUpRightIcon className="size-4" />
                    </Link>
                </div>
            </Cell>
        </Row>
    );
}

function draftDuration(draft: EntryDraft): string {
    const started = clockMinutes(draft.startedClock);
    const ended = clockMinutes(draft.endedClock);

    if (started === null || ended === null || ended <= started) {
        return '—';
    }

    return formatDashboardDuration((ended - started) * 60);
}

function taskLabel(task: Readonly<EditTimeTaskOption>): string {
    return task.jiraKey === null
        ? task.title
        : `${task.jiraKey} · ${task.title}`;
}

type EditProps = {
    readonly draft: EntryDraft;
    readonly projects: readonly EditTimeProjectOption[];
    readonly errors: Readonly<Record<string, string>>;
    readonly processing: boolean;
    readonly isAddRow?: boolean;
    readonly currentProject?: TimeEntryProject | null;
    readonly currentTask?: TimeEntryTask | null;
    readonly startedSuggestion?: string;
    readonly limitToNowIn?: string;
    readonly earliest?: string;
    readonly latest?: string;
    readonly above?: EntryRow | null;
    readonly below?: EntryRow | null;
    readonly onChange: (draft: EntryDraft) => void;
    readonly onCancel: () => void;
    readonly onConfirm: () => void;
};

export function TimeEntryEditRow({
    draft,
    projects,
    errors,
    processing,
    isAddRow = false,
    currentProject = null,
    currentTask = null,
    startedSuggestion,
    limitToNowIn,
    earliest,
    latest,
    above = null,
    below = null,
    onChange,
    onCancel,
    onConfirm,
}: EditProps) {
    const copyFrom = (neighbor: EntryRow | null): (() => void) | undefined => {
        const neighborProjectId = neighbor?.project?.id;

        if (
            neighbor === null ||
            neighborProjectId === undefined ||
            !projects.some((option) => option.id === neighborProjectId)
        ) {
            return undefined;
        }

        return () =>
            onChange({
                ...draft,
                projectId: String(neighborProjectId),
                taskId:
                    neighbor.task === null || neighbor.task.isAdHoc
                        ? null
                        : String(neighbor.task.id),
                newTaskTitle: null,
            });
    };

    const copyAbove = copyFrom(above);
    const copyBelow = copyFrom(below);

    const endedSuggestion =
        addMinutesToClock(draft.startedClock, 60) ||
        addMinutesToClock(startedSuggestion ?? '', 60) ||
        undefined;

    const project =
        projects.find((option) => String(option.id) === draft.projectId) ??
        null;

    const projectOptions = projects.map((option) => ({
        value: String(option.id),
        label: option.name,
    }));

    if (
        currentProject !== null &&
        !projects.some((option) => option.id === currentProject.id)
    ) {
        projectOptions.push({
            value: String(currentProject.id),
            label: currentProject.name,
        });
    }

    const projectTasks = project?.tasks ?? [];

    const taskOptions = projectTasks.map((task) => ({
        value: String(task.id),
        label: taskLabel(task),
    }));

    if (
        currentTask !== null &&
        String(currentTask.id) === draft.taskId &&
        !projectTasks.some((task) => task.id === currentTask.id)
    ) {
        taskOptions.push({
            value: String(currentTask.id),
            label: currentTask.isAdHoc
                ? `${currentTask.title} (one-off)`
                : taskLabel(currentTask),
        });
    }

    if (draft.newTaskTitle !== null) {
        taskOptions.push({
            value: `new:${draft.newTaskTitle}`,
            label: `${draft.newTaskTitle} (one-off)`,
        });
    }

    const taskValue =
        draft.newTaskTitle === null
            ? draft.taskId
            : `new:${draft.newTaskTitle}`;

    return (
        <Row
            data-add-row={isAddRow || undefined}
            data-editing-row={!isAddRow || undefined}
        >
            <Cell>
                <ClockInput
                    autoFocus={!isAddRow}
                    value={draft.startedClock}
                    onChange={(startedClock) =>
                        onChange({ ...draft, startedClock })
                    }
                    ariaLabel="Time started"
                    format={EDIT_TIME_FORMAT}
                    suggested={startedSuggestion}
                    earliest={earliest}
                    latest={latest}
                    invalid={Boolean(errors.started_at)}
                    errorId={INTERVAL_ERRORS_ID}
                />
            </Cell>
            <Cell>
                <ClockInput
                    value={draft.endedClock}
                    onChange={(endedClock) =>
                        onChange({ ...draft, endedClock })
                    }
                    ariaLabel="Time ended"
                    limitToNowIn={limitToNowIn}
                    earliest={earliest}
                    latest={latest}
                    format={EDIT_TIME_FORMAT}
                    anchor={draft.startedClock || undefined}
                    suggested={endedSuggestion}
                    invalid={
                        Boolean(errors.ended_at) ||
                        Boolean(errors.started_at?.startsWith('Overlaps'))
                    }
                    errorId={INTERVAL_ERRORS_ID}
                />
            </Cell>
            <Cell className="text-right font-semibold text-muted-foreground tabular-nums">
                {draftDuration(draft)}
            </Cell>
            <Cell>
                <EntryCombobox
                    ariaLabel="Project"
                    placeholder="Search projects"
                    emptyText="No projects match"
                    options={projectOptions}
                    value={draft.projectId}
                    invalid={Boolean(errors.project_id)}
                    onChange={(value) =>
                        onChange({
                            ...draft,
                            projectId: value,
                            taskId: null,
                            newTaskTitle: null,
                        })
                    }
                />
            </Cell>
            <Cell>
                <EntryCombobox
                    ariaLabel="Task"
                    placeholder="Search tasks"
                    emptyText="No tasks match"
                    options={taskOptions}
                    value={taskValue}
                    disabled={project === null}
                    invalid={Boolean(errors.task_id ?? errors.new_task_title)}
                    createLabel={(search) => `Create one-off task "${search}"`}
                    onCreate={(label) =>
                        onChange({
                            ...draft,
                            taskId: null,
                            newTaskTitle: label,
                        })
                    }
                    onChange={(value) =>
                        onChange({
                            ...draft,
                            taskId: value?.startsWith('new:') ? null : value,
                            newTaskTitle: null,
                        })
                    }
                />
            </Cell>
            <Cell>
                <Input
                    value={draft.reason}
                    maxLength={500}
                    onChange={(event) =>
                        onChange({ ...draft, reason: event.target.value })
                    }
                    placeholder="Reason (required)"
                    className="h-10"
                    aria-label="Reason"
                    aria-invalid={Boolean(errors.reason)}
                    aria-describedby={
                        errors.reason === undefined
                            ? undefined
                            : INTERVAL_ERRORS_ID
                    }
                />
            </Cell>
            <Cell>
                <div className="flex items-center justify-end gap-1">
                    {copyAbove !== undefined && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            onClick={copyAbove}
                            disabled={processing}
                            aria-label="Copy project and task from the interval above"
                            title="Copy project and task from above"
                            className="text-muted-foreground hover:text-foreground"
                        >
                            <ArrowUpIcon className="size-4" />
                        </Button>
                    )}
                    {copyBelow !== undefined && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            onClick={copyBelow}
                            disabled={processing}
                            aria-label="Copy project and task from the interval below"
                            title="Copy project and task from below"
                            className="text-muted-foreground hover:text-foreground"
                        >
                            <ArrowDownIcon className="size-4" />
                        </Button>
                    )}
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        onClick={onCancel}
                        disabled={processing}
                        aria-label={isAddRow ? 'Clear' : 'Cancel edit'}
                        className="text-muted-foreground hover:text-foreground"
                    >
                        <XIcon className="size-4" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        onClick={onConfirm}
                        disabled={processing}
                        aria-busy={processing}
                        aria-label={isAddRow ? 'Add interval' : 'Save changes'}
                        className="bg-accent text-brand hover:bg-accent/70"
                    >
                        <CheckIcon className="size-4" />
                    </Button>
                </div>
            </Cell>
        </Row>
    );
}

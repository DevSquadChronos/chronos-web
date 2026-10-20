import { PencilIcon, Trash2Icon } from 'lucide-react';
import ClockInput from '@/components/time/clock-input';
import EntryCombobox from '@/components/time/entry-combobox';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { TableCell, TableRow } from '@/components/ui/table';
import {
    EDIT_TIME_FORMAT,
    addMinutesToClock,
    clockMinutes,
    formatDuration,
    formatTime,
} from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type {
    EditTimeProjectOption,
    NotWorkingRow as GapRow,
    TimeEntryRow as EntryRow,
} from '@/types/time-entries';

export const INTERVAL_ERRORS_ID = 'interval-errors';

const ROW_CLASSES = 'border-border dark:border-border';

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
    const muted = entry.isRunning && 'text-muted-foreground';
    const startedLabel = formatTime(
        entry.startedAt,
        timezone,
        EDIT_TIME_FORMAT,
    );

    return (
        <TableRow
            data-entry-id={entry.id}
            className={cn(
                ROW_CLASSES,
                entry.isManuallyAdjusted &&
                    'bg-timeline-adjusted/10 hover:bg-timeline-adjusted/15',
                highlighted && 'ring-2 ring-ring ring-inset',
            )}
        >
            <TableCell className={cn('text-right tabular-nums', muted)}>
                {startedLabel}
            </TableCell>
            <TableCell className={cn('text-right tabular-nums', muted)}>
                {entry.endedAt === null ? (
                    <Badge variant="neutral">Running</Badge>
                ) : (
                    formatTime(entry.endedAt, timezone, EDIT_TIME_FORMAT)
                )}
            </TableCell>
            <TableCell className={cn('text-right tabular-nums', muted)}>
                {formatDuration(entry.trackedSeconds)}
            </TableCell>
            <TableCell className={cn('max-w-56 truncate', muted)}>
                <span title={entry.project.name}>{entry.project.name}</span>
            </TableCell>
            <TableCell className={cn('max-w-56 truncate', muted)}>
                <span title={entry.task?.title}>
                    {entry.task?.title ?? '—'}
                </span>
            </TableCell>
            <TableCell className={cn(muted)}>
                {entry.reason ?? '—'}
                {entry.changedBy !== null && (
                    <span className="block text-xs text-muted-foreground">
                        Changed by {entry.changedBy.name}
                    </span>
                )}
            </TableCell>
            <TableCell>
                {!canEdit && <span className="text-muted-foreground">—</span>}
                {canEdit && (
                    <div className="flex items-center gap-1">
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
            </TableCell>
        </TableRow>
    );
}

export function NotWorkingReadRow({
    gap,
    timezone,
}: {
    readonly gap: GapRow;
    readonly timezone: string;
}) {
    return (
        <TableRow
            data-not-working={gap.startedAt}
            className={cn(ROW_CLASSES, 'text-muted-foreground')}
        >
            <TableCell className="text-right tabular-nums">
                {formatTime(gap.startedAt, timezone, EDIT_TIME_FORMAT)}
            </TableCell>
            <TableCell className="text-right tabular-nums">
                {formatTime(gap.endedAt, timezone, EDIT_TIME_FORMAT)}
            </TableCell>
            <TableCell className="text-right tabular-nums">
                {formatDuration(gap.seconds)}
            </TableCell>
            <TableCell className="italic">Not working</TableCell>
            <TableCell className="italic">Not working</TableCell>
            <TableCell>—</TableCell>
            <TableCell />
        </TableRow>
    );
}

function draftDuration(draft: EntryDraft): string {
    const started = clockMinutes(draft.startedClock);
    const ended = clockMinutes(draft.endedClock);

    if (started === null || ended === null || ended <= started) {
        return '—';
    }

    return formatDuration((ended - started) * 60);
}

type EditProps = {
    readonly draft: EntryDraft;
    readonly projects: readonly EditTimeProjectOption[];
    readonly errors: Readonly<Record<string, string>>;
    readonly processing: boolean;
    readonly isAddRow?: boolean;
    readonly disabled?: boolean;
    readonly startedSuggestion?: string;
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
    disabled = false,
    startedSuggestion,
    onChange,
    onCancel,
    onConfirm,
}: EditProps) {
    const endedSuggestion =
        addMinutesToClock(draft.startedClock, 60) || undefined;

    const project =
        projects.find((option) => String(option.id) === draft.projectId) ??
        null;

    const taskOptions = (project?.tasks ?? []).map((task) => ({
        value: String(task.id),
        label: task.title,
    }));

    const taskValue =
        draft.newTaskTitle === null
            ? draft.taskId
            : `new:${draft.newTaskTitle}`;

    const taskWithDraft =
        draft.newTaskTitle === null
            ? taskOptions
            : [
                  ...taskOptions,
                  {
                      value: `new:${draft.newTaskTitle}`,
                      label: `${draft.newTaskTitle} (one-off)`,
                  },
              ];

    return (
        <TableRow
            data-add-row={isAddRow || undefined}
            className={cn(ROW_CLASSES, 'bg-accent/40 hover:bg-accent/40')}
        >
            <TableCell className="align-top">
                <ClockInput
                    autoFocus={!isAddRow}
                    disabled={disabled}
                    value={draft.startedClock}
                    onChange={(startedClock) =>
                        onChange({ ...draft, startedClock })
                    }
                    ariaLabel="Time started"
                    format={EDIT_TIME_FORMAT}
                    suggested={startedSuggestion}
                    invalid={Boolean(errors.started_at)}
                    errorId={INTERVAL_ERRORS_ID}
                />
            </TableCell>
            <TableCell className="align-top">
                <ClockInput
                    disabled={disabled}
                    value={draft.endedClock}
                    onChange={(endedClock) =>
                        onChange({ ...draft, endedClock })
                    }
                    ariaLabel="Time ended"
                    format={EDIT_TIME_FORMAT}
                    anchor={draft.startedClock || undefined}
                    suggested={endedSuggestion}
                    invalid={Boolean(errors.ended_at)}
                    errorId={INTERVAL_ERRORS_ID}
                />
            </TableCell>
            <TableCell className="align-top text-muted-foreground">
                <div className="flex h-11 items-center justify-end tabular-nums">
                    {draftDuration(draft)}
                </div>
            </TableCell>
            <TableCell className="align-top">
                <EntryCombobox
                    ariaLabel="Project"
                    disabled={disabled}
                    placeholder="Type to search projects"
                    options={projects.map((option) => ({
                        value: String(option.id),
                        label: option.name,
                    }))}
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
            </TableCell>
            <TableCell className="align-top">
                <EntryCombobox
                    ariaLabel="Task"
                    placeholder="Type to search tasks"
                    options={taskWithDraft}
                    value={taskValue}
                    disabled={disabled || project === null}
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
            </TableCell>
            <TableCell className="align-top">
                <Input
                    disabled={disabled}
                    value={draft.reason}
                    onChange={(event) =>
                        onChange({ ...draft, reason: event.target.value })
                    }
                    placeholder="Reason (required)"
                    aria-label="Reason"
                    aria-invalid={Boolean(errors.reason)}
                    aria-describedby={
                        errors.reason === undefined
                            ? undefined
                            : INTERVAL_ERRORS_ID
                    }
                />
            </TableCell>
            <TableCell className="align-top">
                <div className="flex h-11 items-center gap-2">
                    <Button
                        type="button"
                        variant="outline-neutral"
                        size="sm"
                        onClick={onCancel}
                        disabled={disabled || processing}
                        aria-label={
                            isAddRow
                                ? 'Clear the new interval'
                                : 'Cancel editing'
                        }
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        onClick={onConfirm}
                        disabled={disabled || processing}
                        aria-busy={processing && !disabled}
                        aria-label="Save interval"
                    >
                        Save
                    </Button>
                </div>
            </TableCell>
        </TableRow>
    );
}

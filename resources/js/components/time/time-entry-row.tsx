import { CheckIcon, PencilIcon, Trash2Icon, XIcon } from 'lucide-react';
import type { ComponentProps } from 'react';
import ClockInput from '@/components/time/clock-input';
import EntryCombobox from '@/components/time/entry-combobox';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDashboardDuration } from '@/lib/dashboard';
import {
    EDIT_TIME_FORMAT,
    addMinutesToClock,
    clockMinutes,
    formatTime,
} from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type {
    EditTimeProjectOption,
    NotWorkingRow as GapRow,
    TimeEntryRow as EntryRow,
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
        <Row
            data-entry-id={entry.id}
            data-adjusted={entry.isManuallyAdjusted || undefined}
            className={cn(
                entry.isManuallyAdjusted && 'bg-timeline-adjusted/14',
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
                <span title={entry.project.name}>{entry.project.name}</span>
            </Cell>
            <Cell className={cn('max-w-56 truncate', muted)}>
                <span title={entry.task?.title}>
                    {entry.task?.title ?? '—'}
                </span>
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
                {canEdit && (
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
}: {
    readonly gap: GapRow;
    readonly timezone: string;
}) {
    return (
        <Row data-not-working={gap.startedAt} className="text-muted-foreground">
            <Cell className="text-right tabular-nums">
                {formatTime(gap.startedAt, timezone, EDIT_TIME_FORMAT)}
            </Cell>
            <Cell className="text-right tabular-nums">
                {formatTime(gap.endedAt, timezone, EDIT_TIME_FORMAT)}
            </Cell>
            <Cell className="text-right tabular-nums">
                {formatDashboardDuration(gap.seconds)}
            </Cell>
            <Cell>Not working</Cell>
            <Cell>Not working</Cell>
            <Cell>—</Cell>
            <Cell />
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

type EditProps = {
    readonly draft: EntryDraft;
    readonly projects: readonly EditTimeProjectOption[];
    readonly errors: Readonly<Record<string, string>>;
    readonly processing: boolean;
    readonly isAddRow?: boolean;
    readonly startedSuggestion?: string;
    readonly limitToNowIn?: string;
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
    startedSuggestion,
    limitToNowIn,
    onChange,
    onCancel,
    onConfirm,
}: EditProps) {
    const endedSuggestion =
        addMinutesToClock(draft.startedClock, 60) ||
        addMinutesToClock(startedSuggestion ?? '', 60) ||
        undefined;

    const project =
        projects.find((option) => String(option.id) === draft.projectId) ??
        null;

    const taskOptions = (project?.tasks ?? []).map((task) => ({
        value: String(task.id),
        label: task.title,
    }));

    return (
        <Row data-add-row={isAddRow || undefined}>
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
                    value={draft.taskId}
                    disabled={project === null}
                    invalid={Boolean(errors.task_id)}
                    onChange={(value) => onChange({ ...draft, taskId: value })}
                />
            </Cell>
            <Cell>
                <Input
                    value={draft.reason}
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

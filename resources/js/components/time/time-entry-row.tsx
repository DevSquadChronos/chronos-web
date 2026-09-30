import {
    ArrowUpFromDotIcon,
    CheckIcon,
    PencilIcon,
    PlusIcon,
    Trash2Icon,
    XIcon,
} from 'lucide-react';
import InputError from '@/components/input-error';
import EntryCombobox from '@/components/time/entry-combobox';
import { Input } from '@/components/ui/input';
import { TableCell, TableRow } from '@/components/ui/table';
import { formatClock, formatDuration, maskClock } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type {
    EditTimeProjectOption,
    NotWorkingRow as GapRow,
    TimeEntryRow as EntryRow,
} from '@/types/time-entries';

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
    readonly onAddAbove: () => void;
};

export function TimeEntryReadRow({
    entry,
    timezone,
    highlighted,
    canEdit,
    onEdit,
    onDelete,
    onAddAbove,
}: ReadProps) {
    const muted = entry.isRunning;

    return (
        <TableRow
            data-entry-id={entry.id}
            className={cn(
                entry.isManuallyAdjusted && 'bg-amber-50 dark:bg-amber-950/30',
                highlighted &&
                    'ring-2 ring-indigo-500 ring-inset dark:ring-indigo-400',
            )}
        >
            <TableCell className={cn('text-right', muted && 'text-slate-400')}>
                {formatClock(entry.startedAt, timezone)}
            </TableCell>
            <TableCell className={cn('text-right', muted && 'text-slate-400')}>
                {entry.endedAt === null
                    ? 'Running'
                    : formatClock(entry.endedAt, timezone)}
            </TableCell>
            <TableCell className={cn('text-right', muted && 'text-slate-400')}>
                {formatDuration(entry.trackedSeconds)}
            </TableCell>
            <TableCell className={cn(muted && 'text-slate-400')}>
                {entry.project.name}
            </TableCell>
            <TableCell className={cn(muted && 'text-slate-400')}>
                {entry.task?.title ?? '—'}
            </TableCell>
            <TableCell className={cn(muted && 'text-slate-400')}>
                {entry.reason ?? '—'}
                {entry.changedBy !== null && (
                    <span className="block text-xs text-slate-500 dark:text-slate-400">
                        Changed by {entry.changedBy.name}
                    </span>
                )}
            </TableCell>
            <TableCell>
                {!canEdit && (
                    <span className="text-slate-400 dark:text-slate-500">
                        —
                    </span>
                )}
                {canEdit && (
                    <div className="flex items-center gap-4">
                        <button
                            type="button"
                            data-entry-edit
                            onClick={onEdit}
                            disabled={entry.isRunning}
                            aria-label={`Edit the entry starting at ${formatClock(entry.startedAt, timezone)}`}
                            className="rounded-sm text-slate-500 transition-colors hover:text-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-40 dark:text-slate-400 dark:hover:text-indigo-400 dark:focus-visible:ring-indigo-400"
                        >
                            <PencilIcon className="size-5" />
                        </button>
                        <button
                            type="button"
                            onClick={onDelete}
                            disabled={entry.isRunning}
                            aria-label={`Remove the entry starting at ${formatClock(entry.startedAt, timezone)}`}
                            className="rounded-sm text-slate-500 transition-colors hover:text-danger-600 focus-visible:ring-2 focus-visible:ring-danger-500 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-40 dark:text-slate-400 dark:hover:text-danger-400 dark:focus-visible:ring-danger-400"
                        >
                            <Trash2Icon className="size-5" />
                        </button>
                        <button
                            type="button"
                            onClick={onAddAbove}
                            aria-label={`Add an entry before ${formatClock(entry.startedAt, timezone)}`}
                            className="rounded-sm text-slate-500 transition-colors hover:text-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:text-slate-400 dark:hover:text-indigo-400 dark:focus-visible:ring-indigo-400"
                        >
                            <ArrowUpFromDotIcon className="size-5" />
                        </button>
                    </div>
                )}
            </TableCell>
        </TableRow>
    );
}

export function NotWorkingReadRow({
    gap,
    timezone,
    canEdit,
    onAdd,
}: {
    readonly gap: GapRow;
    readonly timezone: string;
    readonly canEdit: boolean;
    readonly onAdd: () => void;
}) {
    return (
        <TableRow
            data-not-working={gap.startedAt}
            className="text-slate-400 dark:text-slate-500"
        >
            <TableCell className="text-right tabular-nums">
                {formatClock(gap.startedAt, timezone)}
            </TableCell>
            <TableCell className="text-right tabular-nums">
                {formatClock(gap.endedAt, timezone)}
            </TableCell>
            <TableCell className="text-right tabular-nums">
                {formatDuration(gap.seconds)}
            </TableCell>
            <TableCell>Not Working</TableCell>
            <TableCell>Not Working</TableCell>
            <TableCell>—</TableCell>
            <TableCell>
                {!canEdit && (
                    <span className="text-slate-400 dark:text-slate-500">
                        —
                    </span>
                )}
                {canEdit && (
                    <div className="flex items-center gap-4">
                        <button
                            type="button"
                            data-gap-add
                            onClick={onAdd}
                            aria-label={`Add an entry between ${formatClock(gap.startedAt, timezone)} and ${formatClock(gap.endedAt, timezone)}`}
                            className="rounded-sm text-slate-500 transition-colors hover:text-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:outline-none dark:text-slate-400 dark:hover:text-indigo-400 dark:focus-visible:ring-indigo-400"
                        >
                            <PlusIcon className="size-5" />
                        </button>
                    </div>
                )}
            </TableCell>
        </TableRow>
    );
}

type EditProps = {
    readonly draft: EntryDraft;
    readonly projects: readonly EditTimeProjectOption[];
    readonly errors: Readonly<Record<string, string>>;
    readonly processing: boolean;
    readonly onChange: (draft: EntryDraft) => void;
    readonly onCancel: () => void;
    readonly onConfirm: () => void;
};

export function TimeEntryEditRow({
    draft,
    projects,
    errors,
    processing,
    onChange,
    onCancel,
    onConfirm,
}: EditProps) {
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
        <TableRow className="bg-indigo-50/50 dark:bg-indigo-950/20">
            <TableCell>
                <Input
                    autoFocus
                    value={draft.startedClock}
                    onChange={(event) =>
                        onChange({
                            ...draft,
                            startedClock: maskClock(event.target.value),
                        })
                    }
                    placeholder="00:00"
                    inputMode="numeric"
                    maxLength={5}
                    aria-label="Time started"
                    aria-invalid={Boolean(errors.started_at)}
                    aria-describedby={
                        errors.started_at === undefined
                            ? undefined
                            : 'entry-error-started-at'
                    }
                    className="w-24 text-right"
                />
                <InputError
                    id="entry-error-started-at"
                    message={errors.started_at}
                    className="max-w-56 pt-1 text-xs whitespace-normal"
                />
            </TableCell>
            <TableCell>
                <Input
                    value={draft.endedClock}
                    onChange={(event) =>
                        onChange({
                            ...draft,
                            endedClock: maskClock(event.target.value),
                        })
                    }
                    placeholder="00:00"
                    inputMode="numeric"
                    maxLength={5}
                    aria-label="Time ended"
                    aria-invalid={Boolean(errors.ended_at)}
                    aria-describedby={
                        errors.ended_at === undefined
                            ? undefined
                            : 'entry-error-ended-at'
                    }
                    className="w-24 text-right"
                />
                <InputError
                    id="entry-error-ended-at"
                    message={errors.ended_at}
                    className="max-w-56 pt-1 text-xs whitespace-normal"
                />
            </TableCell>
            <TableCell className="text-right text-slate-400">—</TableCell>
            <TableCell>
                <EntryCombobox
                    ariaLabel="Project"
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
                <InputError
                    id="entry-error-project"
                    message={errors.project_id}
                    className="max-w-56 pt-1 text-xs whitespace-normal"
                />
            </TableCell>
            <TableCell>
                <EntryCombobox
                    ariaLabel="Task"
                    placeholder="Type to search tasks"
                    options={taskWithDraft}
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
                <InputError
                    id="entry-error-task"
                    message={errors.task_id ?? errors.new_task_title}
                    className="max-w-56 pt-1 text-xs whitespace-normal"
                />
            </TableCell>
            <TableCell>
                <Input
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
                            : 'entry-error-reason'
                    }
                />
                <InputError
                    id="entry-error-reason"
                    message={errors.reason}
                    className="max-w-56 pt-1 text-xs whitespace-normal"
                />
            </TableCell>
            <TableCell>
                <div className="flex items-center gap-4">
                    <button
                        type="button"
                        onClick={onCancel}
                        disabled={processing}
                        aria-label="Cancel this edit"
                        className="rounded-sm text-slate-500 transition-colors hover:text-slate-900 focus-visible:ring-2 focus-visible:ring-slate-500 focus-visible:outline-none disabled:opacity-40 dark:text-slate-400 dark:hover:text-slate-100 dark:focus-visible:ring-slate-400"
                    >
                        <XIcon className="size-5" />
                    </button>
                    <button
                        type="button"
                        onClick={onConfirm}
                        disabled={processing}
                        aria-label="Save this entry"
                        className="rounded-sm text-emerald-600 transition-colors hover:text-emerald-700 focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:outline-none disabled:opacity-40 dark:text-emerald-400 dark:hover:text-emerald-300 dark:focus-visible:ring-emerald-400"
                    >
                        <CheckIcon className="size-5" />
                    </button>
                </div>
            </TableCell>
        </TableRow>
    );
}

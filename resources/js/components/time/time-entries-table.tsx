import { router } from '@inertiajs/react';
import { CircleAlertIcon } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import PaginationFooter from '@/components/pagination-footer';
import DeleteTimeEntryDialog from '@/components/time/delete-time-entry-dialog';
import {
    INTERVAL_ERRORS_ID,
    NotWorkingReadRow,
    TimeEntryEditRow,
    TimeEntryReadRow,
} from '@/components/time/time-entry-row';
import type { EntryDraft } from '@/components/time/time-entry-row';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTimeEntryShortcuts } from '@/hooks/use-time-entry-shortcuts';
import { formatDashboardDuration } from '@/lib/dashboard';
import {
    addMinutesToClock,
    clockToInstant,
    formatClock,
    localDateOf,
} from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import entryRoutes from '@/routes/time/entries';
import type { Paginator } from '@/types/pagination';
import type {
    EditTimeProjectOption,
    NotWorkingRow as GapRow,
    EditTimeSummary,
    TimeEntryRow as EntryRow,
    TimelineBand,
} from '@/types/time-entries';

const ONLY = ['entries', 'notWorking'];

const HEAD_CLASSES =
    'text-xs font-semibold tracking-wide text-muted-foreground uppercase dark:text-muted-foreground';

const ERROR_ORDER = [
    'started_at',
    'ended_at',
    'project_id',
    'task_id',
    'new_task_title',
    'reason',
    'version',
];

function orderedMessages(errors: Readonly<Record<string, string>>): string[] {
    const keys = Object.keys(errors).sort((left, right) => {
        const leftRank = ERROR_ORDER.indexOf(left);
        const rightRank = ERROR_ORDER.indexOf(right);

        return (
            (leftRank === -1 ? ERROR_ORDER.length : leftRank) -
            (rightRank === -1 ? ERROR_ORDER.length : rightRank)
        );
    });

    return [...new Set(keys.map((key) => errors[key]))];
}

function IntervalErrors({
    errors,
}: {
    readonly errors: Readonly<Record<string, string>>;
}) {
    const messages = orderedMessages(errors);

    if (messages.length === 0) {
        return null;
    }

    return (
        <div
            id={INTERVAL_ERRORS_ID}
            role="alert"
            className="mb-4 flex gap-3 rounded-xl border border-danger-200 bg-danger-50 px-4 py-3 text-sm text-danger-700 dark:border-danger-900 dark:bg-danger-950/40 dark:text-danger-300"
        >
            <CircleAlertIcon aria-hidden className="mt-0.5 size-4 shrink-0" />
            <div className="flex flex-col gap-1">
                <p className="font-semibold">Fix this interval before saving</p>
                <ul className="flex flex-col gap-0.5">
                    {messages.map((message) => (
                        <li key={message}>{message}</li>
                    ))}
                </ul>
            </div>
        </div>
    );
}

type Row =
    | { readonly kind: 'worked'; readonly entry: EntryRow }
    | { readonly kind: 'notWorking'; readonly gap: GapRow };

function startOf(row: Row): string {
    return row.kind === 'worked' ? row.entry.startedAt : row.gap.startedAt;
}

function lastEndedClock(
    timeline: readonly TimelineBand[],
    date: string,
    timezone: string,
): string {
    const lastEnd = timeline.reduce<string | null>(
        (latest, band) =>
            band.endedAt !== null && (latest === null || band.endedAt > latest)
                ? band.endedAt
                : latest,
        null,
    );

    if (lastEnd === null || localDateOf(lastEnd, timezone) !== date) {
        return '';
    }

    return formatClock(lastEnd, timezone);
}

function freshAddDraft(startedClock: string): EntryDraft {
    return {
        startedClock,
        endedClock: addMinutesToClock(startedClock, 60),
        projectId: null,
        taskId: null,
        newTaskTitle: null,
        reason: '',
    };
}

type Props = {
    readonly entries: Paginator<EntryRow>;
    readonly notWorking: readonly GapRow[];
    readonly timeline: readonly TimelineBand[];
    readonly summary: Readonly<EditTimeSummary>;
    readonly projects: readonly EditTimeProjectOption[];
    readonly organization: string;
    readonly date: string;
    readonly timezone: string;
    readonly highlightedEntryId: number | null;
    readonly canEdit: boolean;
    readonly readOnlyReason: string | null;
    readonly memberId: number | null;
};

export default function TimeEntriesTable({
    entries,
    notWorking,
    timeline,
    summary,
    projects,
    organization,
    date,
    timezone,
    highlightedEntryId,
    canEdit,
    readOnlyReason,
    memberId,
}: Props) {
    const [editingId, setEditingId] = useState<number | null>(null);
    const [draft, setDraft] = useState<EntryDraft | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const [pendingDelete, setPendingDelete] = useState<EntryRow | null>(null);
    const suggestedStart = lastEndedClock(timeline, date, timezone);
    const [addDraft, setAddDraft] = useState(() =>
        freshAddDraft(suggestedStart),
    );
    const [previousTimeline, setPreviousTimeline] = useState(timeline);
    const container = useRef<HTMLDivElement>(null);

    if (timeline !== previousTimeline) {
        setPreviousTimeline(timeline);
        setAddDraft(freshAddDraft(suggestedStart));
    }

    const tracked = entries.data;

    const rows = useMemo<Row[]>(() => {
        const merged: Row[] = [
            ...notWorking.map((gap): Row => ({ kind: 'notWorking', gap })),
            ...tracked.map((entry): Row => ({ kind: 'worked', entry })),
        ];

        return merged.sort((left, right) => {
            if (startOf(left) !== startOf(right)) {
                return startOf(left) < startOf(right) ? -1 : 1;
            }

            if (left.kind === right.kind) {
                return 0;
            }

            return left.kind === 'notWorking' ? -1 : 1;
        });
    }, [notWorking, tracked]);

    const startEditing = useCallback(
        (entry: EntryRow) => {
            setEditingId(entry.id);
            setAddDraft(freshAddDraft(suggestedStart));
            setErrors({});
            setDraft({
                startedClock: formatClock(entry.startedAt, timezone),
                endedClock: formatClock(entry.endedAt, timezone),
                projectId: String(entry.project.id),
                taskId: entry.task === null ? null : String(entry.task.id),
                newTaskTitle: null,
                reason: '',
            });
        },
        [suggestedStart, timezone],
    );

    const cancelEditing = useCallback(() => {
        setEditingId(null);
        setDraft(null);
        setErrors({});
    }, []);

    const changeDraft = useCallback((next: EntryDraft) => {
        setDraft(next);
        setErrors({});
    }, []);

    const changeAddDraft = useCallback((next: EntryDraft) => {
        setAddDraft(next);
        setErrors({});
    }, []);

    const resetAdding = useCallback(() => {
        setAddDraft(freshAddDraft(suggestedStart));
        setErrors({});
    }, [suggestedStart]);

    const confirmAdding = useCallback(() => {
        const startedAt = clockToInstant(addDraft.startedClock, date, timezone);
        const endedAt = clockToInstant(addDraft.endedClock, date, timezone);

        if (startedAt === null || endedAt === null) {
            setErrors({
                ...(startedAt === null
                    ? { started_at: 'Enter a valid time.' }
                    : {}),
                ...(endedAt === null
                    ? { ended_at: 'Enter a valid time.' }
                    : {}),
            });

            return;
        }

        setProcessing(true);

        router.post(
            entryRoutes.store.url({ organization }),
            {
                date,
                started_at: startedAt,
                ended_at: endedAt,
                project_id:
                    addDraft.projectId === null
                        ? null
                        : Number(addDraft.projectId),
                task_id:
                    addDraft.taskId === null ? null : Number(addDraft.taskId),
                new_task_title: addDraft.newTaskTitle,
                reason: addDraft.reason,
                member: memberId,
            },
            {
                preserveScroll: true,
                onSuccess: () => setErrors({}),
                onError: (received) =>
                    setErrors(received as Record<string, string>),
                onFinish: () => setProcessing(false),
            },
        );
    }, [addDraft, date, memberId, organization, timezone]);

    const confirmEditing = useCallback(
        (entry: EntryRow) => {
            if (draft === null) {
                return;
            }

            const startedAt = clockToInstant(
                draft.startedClock,
                date,
                timezone,
            );
            const endedAt = clockToInstant(draft.endedClock, date, timezone);

            if (startedAt === null || endedAt === null) {
                setErrors({
                    ...(startedAt === null
                        ? { started_at: 'Enter a valid time.' }
                        : {}),
                    ...(endedAt === null
                        ? { ended_at: 'Enter a valid time.' }
                        : {}),
                });

                return;
            }

            setProcessing(true);

            router.put(
                entryRoutes.update.url({ organization, timeEntry: entry.id }),
                {
                    date,
                    started_at: startedAt,
                    ended_at: endedAt,
                    project_id: Number(draft.projectId),
                    task_id:
                        draft.taskId === null ? null : Number(draft.taskId),
                    new_task_title: draft.newTaskTitle,
                    reason: draft.reason,
                    version: entry.version,
                    member: memberId,
                },
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        cancelEditing();
                    },
                    onError: (received) => {
                        const failures = received as Record<string, string>;

                        setErrors(failures);

                        if (failures.version !== undefined) {
                            toast.error(failures.version);
                        }
                    },
                    onFinish: () => setProcessing(false),
                },
            );
        },
        [cancelEditing, date, draft, memberId, organization, timezone],
    );

    const confirmDelete = useCallback(
        (entry: EntryRow, reason: string) => {
            setProcessing(true);

            router.delete(
                entryRoutes.destroy.url({
                    organization,
                    timeEntry: entry.id,
                }),
                {
                    data: { reason, version: entry.version, member: memberId },
                    preserveScroll: true,
                    onSuccess: () => setPendingDelete(null),
                    onError: (received) => {
                        const failures = received as Record<string, string>;

                        toast.error(
                            failures.version ??
                                failures.reason ??
                                'The entry could not be removed.',
                        );
                    },
                    onFinish: () => setProcessing(false),
                },
            );
        },
        [memberId, organization],
    );

    useEffect(() => {
        if (highlightedEntryId === null || container.current === null) {
            return;
        }

        container.current
            .querySelector(`[data-entry-id="${highlightedEntryId}"]`)
            ?.scrollIntoView({ block: 'center' });
    }, [highlightedEntryId]);

    const editingEntry =
        tracked.find((entry) => entry.id === editingId) ?? null;

    useTimeEntryShortcuts({
        container,
        editing: editingEntry !== null,
        onEditFocused: (entryId) => {
            const entry = tracked.find((row) => row.id === entryId);

            if (entry !== undefined && !entry.isRunning) {
                startEditing(entry);
            }
        },
        onCommit: () => {
            if (editingEntry !== null) {
                confirmEditing(editingEntry);
            }
        },
        onCancel: cancelEditing,
        onCommitAdding: confirmAdding,
        onCancelAdding: resetAdding,
    });

    return (
        <>
            <IntervalErrors errors={errors} />

            <div ref={container} className="w-full overflow-x-auto">
                <Table>
                    <TableHeader className="bg-muted dark:bg-muted [&_tr]:border-border [&_tr]:hover:bg-muted dark:[&_tr]:border-border dark:[&_tr]:hover:bg-muted">
                        <TableRow>
                            <TableHead
                                className={cn(HEAD_CLASSES, 'text-right')}
                            >
                                Started
                            </TableHead>
                            <TableHead
                                className={cn(HEAD_CLASSES, 'text-right')}
                            >
                                Ended
                            </TableHead>
                            <TableHead
                                className={cn(HEAD_CLASSES, 'text-right')}
                            >
                                Total
                            </TableHead>
                            <TableHead className={HEAD_CLASSES}>
                                Project
                            </TableHead>
                            <TableHead className={HEAD_CLASSES}>Task</TableHead>
                            <TableHead className={HEAD_CLASSES}>
                                Reason
                            </TableHead>
                            <TableHead className={HEAD_CLASSES}>
                                Actions
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {canEdit && (
                            <TimeEntryEditRow
                                isAddRow
                                disabled={editingId !== null}
                                draft={addDraft}
                                projects={projects}
                                errors={editingId === null ? errors : {}}
                                processing={processing}
                                startedSuggestion={suggestedStart || undefined}
                                onChange={changeAddDraft}
                                onCancel={resetAdding}
                                onConfirm={confirmAdding}
                            />
                        )}

                        {!canEdit && rows.length === 0 && (
                            <TableEmpty colSpan={7}>
                                Nothing was tracked on this day.
                            </TableEmpty>
                        )}

                        {rows.map((row) => {
                            if (row.kind === 'notWorking') {
                                return (
                                    <NotWorkingReadRow
                                        key={`gap-${row.gap.startedAt}`}
                                        gap={row.gap}
                                        timezone={timezone}
                                    />
                                );
                            }

                            const entry = row.entry;

                            return entry.id === editingId && draft !== null ? (
                                <TimeEntryEditRow
                                    key={entry.id}
                                    draft={draft}
                                    projects={projects}
                                    errors={errors}
                                    processing={processing}
                                    onChange={changeDraft}
                                    onCancel={cancelEditing}
                                    onConfirm={() => confirmEditing(entry)}
                                />
                            ) : (
                                <TimeEntryReadRow
                                    key={entry.id}
                                    entry={entry}
                                    timezone={timezone}
                                    highlighted={
                                        entry.id === highlightedEntryId
                                    }
                                    canEdit={canEdit}
                                    onEdit={() => startEditing(entry)}
                                    onDelete={() => setPendingDelete(entry)}
                                />
                            );
                        })}
                    </TableBody>
                    <TableFooter className="border-border bg-muted/60 dark:border-border">
                        <TableRow className="border-0 hover:bg-transparent">
                            <TableCell
                                colSpan={2}
                                className="text-sm font-semibold text-foreground"
                            >
                                Total
                            </TableCell>
                            <TableCell className="text-right font-extrabold text-foreground tabular-nums">
                                {formatDashboardDuration(
                                    summary.trackedSeconds,
                                )}
                            </TableCell>
                            <TableCell colSpan={4} />
                        </TableRow>
                    </TableFooter>
                </Table>
            </div>

            <PaginationFooter paginator={entries} only={ONLY} />

            {!canEdit && readOnlyReason !== null && (
                <p className="pt-4 text-sm text-muted-foreground">
                    {readOnlyReason}
                </p>
            )}

            <DeleteTimeEntryDialog
                key={pendingDelete?.id ?? 'no-pending-delete'}
                entry={pendingDelete}
                timezone={timezone}
                forOtherMember={memberId !== null}
                processing={processing}
                onCancel={() => setPendingDelete(null)}
                onConfirm={confirmDelete}
            />
        </>
    );
}

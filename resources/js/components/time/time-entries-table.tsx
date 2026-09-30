import { router } from '@inertiajs/react';
import { PlusIcon } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import PaginationFooter from '@/components/pagination-footer';
import DeleteTimeEntryDialog from '@/components/time/delete-time-entry-dialog';
import {
    NotWorkingReadRow,
    TimeEntryEditRow,
    TimeEntryReadRow,
} from '@/components/time/time-entry-row';
import type { EntryDraft } from '@/components/time/time-entry-row';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTimeEntryShortcuts } from '@/hooks/use-time-entry-shortcuts';
import {
    SECONDS_IN_DAY,
    clockToInstant,
    formatClock,
    secondsIntoDay,
} from '@/lib/time-entries';
import entryRoutes from '@/routes/time/entries';
import type { Paginator } from '@/types/pagination';
import type {
    EditTimeProjectOption,
    NotWorkingRow as GapRow,
    TimeEntryRow as EntryRow,
} from '@/types/time-entries';

const ONLY = ['entries', 'notWorking'];

type Row =
    | { readonly kind: 'worked'; readonly entry: EntryRow }
    | { readonly kind: 'notWorking'; readonly gap: GapRow };

function startOf(row: Row): string {
    return row.kind === 'worked' ? row.entry.startedAt : row.gap.startedAt;
}

type Props = {
    readonly entries: Paginator<EntryRow>;
    readonly notWorking: readonly GapRow[];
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
    const [adding, setAdding] = useState(false);
    const [addingInGapAt, setAddingInGapAt] = useState<string | null>(null);
    const container = useRef<HTMLDivElement>(null);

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

    const startAdding = useCallback(
        (before?: EntryRow) => {
            const index = before === undefined ? -1 : tracked.indexOf(before);
            const previous = index > 0 ? tracked[index - 1] : null;

            setEditingId(null);
            setAdding(true);
            setAddingInGapAt(null);
            setErrors({});
            setDraft({
                startedClock:
                    previous?.endedAt == null
                        ? ''
                        : formatClock(previous.endedAt, timezone),
                endedClock:
                    before === undefined
                        ? ''
                        : formatClock(before.startedAt, timezone),
                projectId:
                    before === undefined ? null : String(before.project.id),
                taskId: null,
                newTaskTitle: null,
                reason: '',
            });
        },
        [timezone, tracked],
    );

    const startAddingInGap = useCallback(
        (gap: GapRow) => {
            setEditingId(null);
            setAdding(true);
            setAddingInGapAt(gap.startedAt);
            setErrors({});
            setDraft({
                startedClock: formatClock(gap.startedAt, timezone),
                endedClock:
                    secondsIntoDay(gap.endedAt, date, timezone) >=
                    SECONDS_IN_DAY
                        ? ''
                        : formatClock(gap.endedAt, timezone),
                projectId: null,
                taskId: null,
                newTaskTitle: null,
                reason: '',
            });
        },
        [date, timezone],
    );

    const startEditing = useCallback(
        (entry: EntryRow) => {
            setAdding(false);
            setAddingInGapAt(null);
            setEditingId(entry.id);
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
        [timezone],
    );

    const cancelEditing = useCallback(() => {
        setEditingId(null);
        setAdding(false);
        setAddingInGapAt(null);
        setDraft(null);
        setErrors({});
    }, []);

    const changeDraft = useCallback((next: EntryDraft) => {
        setDraft(next);
        setErrors({});
    }, []);

    const confirmAdding = useCallback(() => {
        if (draft === null) {
            return;
        }

        const startedAt = clockToInstant(draft.startedClock, date, timezone);
        const endedAt = clockToInstant(draft.endedClock, date, timezone);

        if (startedAt === null || endedAt === null) {
            setErrors({
                ...(startedAt === null
                    ? { started_at: 'Use the HH:MM format.' }
                    : {}),
                ...(endedAt === null
                    ? { ended_at: 'Use the HH:MM format.' }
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
                    draft.projectId === null ? null : Number(draft.projectId),
                task_id: draft.taskId === null ? null : Number(draft.taskId),
                new_task_title: draft.newTaskTitle,
                reason: draft.reason,
                member: memberId,
            },
            {
                preserveScroll: true,
                onSuccess: () => cancelEditing(),
                onError: (received) =>
                    setErrors(received as Record<string, string>),
                onFinish: () => setProcessing(false),
            },
        );
    }, [cancelEditing, date, draft, memberId, organization, timezone]);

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
                        ? { started_at: 'Use the HH:MM format.' }
                        : {}),
                    ...(endedAt === null
                        ? { ended_at: 'Use the HH:MM format.' }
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
        editing: adding || editingEntry !== null,
        onEditFocused: (entryId) => {
            const entry = tracked.find((row) => row.id === entryId);

            if (entry !== undefined && !entry.isRunning) {
                startEditing(entry);
            }
        },
        onCommit: () => {
            if (adding) {
                confirmAdding();

                return;
            }

            if (editingEntry !== null) {
                confirmEditing(editingEntry);
            }
        },
        onCancel: cancelEditing,
    });

    return (
        <>
            <div ref={container} className="w-full overflow-x-auto">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead className="text-right">
                                Time Started
                            </TableHead>
                            <TableHead className="text-right">
                                Time Ended
                            </TableHead>
                            <TableHead className="text-right">
                                Total Time
                            </TableHead>
                            <TableHead>Project</TableHead>
                            <TableHead>Task</TableHead>
                            <TableHead>Reason</TableHead>
                            <TableHead>Action</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.length === 0 && (
                            <TableEmpty colSpan={7}>
                                Nothing was tracked on this day.
                            </TableEmpty>
                        )}

                        {rows.map((row) => {
                            if (row.kind === 'notWorking') {
                                return addingInGapAt === row.gap.startedAt &&
                                    draft !== null ? (
                                    <TimeEntryEditRow
                                        key={`gap-${row.gap.startedAt}`}
                                        draft={draft}
                                        projects={projects}
                                        errors={errors}
                                        processing={processing}
                                        onChange={changeDraft}
                                        onCancel={cancelEditing}
                                        onConfirm={confirmAdding}
                                    />
                                ) : (
                                    <NotWorkingReadRow
                                        key={`gap-${row.gap.startedAt}`}
                                        gap={row.gap}
                                        timezone={timezone}
                                        canEdit={canEdit}
                                        onAdd={() => startAddingInGap(row.gap)}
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
                                    onAddAbove={() => startAdding(entry)}
                                />
                            );
                        })}

                        {adding && addingInGapAt === null && draft !== null && (
                            <TimeEntryEditRow
                                draft={draft}
                                projects={projects}
                                errors={errors}
                                processing={processing}
                                onChange={changeDraft}
                                onCancel={cancelEditing}
                                onConfirm={confirmAdding}
                            />
                        )}
                    </TableBody>
                </Table>
            </div>

            <PaginationFooter paginator={entries} only={ONLY} />

            <div className="pt-4">
                {canEdit ? (
                    <Button
                        variant="outline"
                        onClick={() => startAdding()}
                        disabled={adding || editingId !== null}
                    >
                        <PlusIcon />
                        Add entry
                    </Button>
                ) : (
                    readOnlyReason !== null && (
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            {readOnlyReason}
                        </p>
                    )
                )}
            </div>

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

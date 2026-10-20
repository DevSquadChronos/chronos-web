import { router } from '@inertiajs/react';
import { CircleAlertIcon } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import PaginationFooter from '@/components/pagination-footer';
import DeleteTimeEntryDialog from '@/components/time/delete-time-entry-dialog';
import {
    Cell,
    INTERVAL_ERRORS_ID,
    NotWorkingReadRow,
    TimeEntryEditRow,
    TimeEntryReadRow,
} from '@/components/time/time-entry-row';
import type { EntryDraft } from '@/components/time/time-entry-row';
import { useTimeEntryShortcuts } from '@/hooks/use-time-entry-shortcuts';
import { formatDashboardDuration } from '@/lib/dashboard';
import {
    clockToInstant,
    formatClock,
    localDateOf,
    todayIn,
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
    'px-3 text-left text-xs font-bold tracking-[0.08em] whitespace-nowrap text-white uppercase first:pl-6 last:pr-6';

const ERROR_ORDER = [
    'started_at',
    'ended_at',
    'project_id',
    'task_id',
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
    repeated = false,
}: {
    readonly errors: Readonly<Record<string, string>>;
    readonly repeated?: boolean;
}) {
    const messages = orderedMessages(errors);

    if (messages.length === 0) {
        return null;
    }

    return (
        <div
            id={repeated ? undefined : INTERVAL_ERRORS_ID}
            role={repeated ? undefined : 'alert'}
            aria-hidden={repeated || undefined}
            className="flex items-start gap-3 rounded-2xl bg-danger-50 px-3 py-2 text-sm text-danger-700 dark:bg-danger-500/14 dark:text-danger-300"
        >
            <CircleAlertIcon aria-hidden className="mt-0.5 size-4 shrink-0" />
            <div className="flex min-w-0 flex-col gap-0.5">
                <p className="font-semibold">Fix this interval before saving</p>
                <p className="text-pretty">{messages.join(' ')}</p>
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

function lastEndedInstant(
    timeline: readonly TimelineBand[],
    date: string,
    timezone: string,
): string | null {
    const lastEnd = timeline.reduce<string | null>(
        (latest, band) =>
            band.endedAt !== null && (latest === null || band.endedAt > latest)
                ? band.endedAt
                : latest,
        null,
    );

    return lastEnd === null || localDateOf(lastEnd, timezone) !== date
        ? null
        : lastEnd;
}

/**
 * The form only shows minutes, so a clock that still matches the instant it
 * came from sends that instant back with its seconds. Rounding it down to the
 * minute would overlap the interval right before it by a few seconds.
 */
function instantFor(
    clock: string,
    exact: string | null,
    date: string,
    timezone: string,
): string | null {
    if (exact !== null && formatClock(exact, timezone) === clock) {
        return exact;
    }

    return clockToInstant(clock, date, timezone);
}

function freshAddDraft(): EntryDraft {
    return {
        startedClock: '',
        endedClock: '',
        projectId: null,
        taskId: null,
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
    const lastEnd = lastEndedInstant(timeline, date, timezone);
    const suggestedStart =
        lastEnd === null ? '' : formatClock(lastEnd, timezone);
    const [addDraft, setAddDraft] = useState(freshAddDraft);
    const limitToNowIn = date === todayIn(timezone) ? timezone : undefined;
    const [previousTimeline, setPreviousTimeline] = useState(timeline);
    const container = useRef<HTMLDivElement>(null);

    if (timeline !== previousTimeline) {
        setPreviousTimeline(timeline);
        setAddDraft(freshAddDraft());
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
            setAddDraft(freshAddDraft());
            setErrors({});
            setDraft({
                startedClock: formatClock(entry.startedAt, timezone),
                endedClock: formatClock(entry.endedAt, timezone),
                projectId: String(entry.project.id),
                taskId: entry.task === null ? null : String(entry.task.id),
                reason: entry.reason ?? '',
            });
        },
        [timezone],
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
        setAddDraft(freshAddDraft());
        setErrors({});
    }, []);

    const confirmAdding = useCallback(() => {
        const startedAt = instantFor(
            addDraft.startedClock,
            lastEnd,
            date,
            timezone,
        );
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
    }, [addDraft, date, lastEnd, memberId, organization, timezone]);

    const confirmEditing = useCallback(
        (entry: EntryRow) => {
            if (draft === null) {
                return;
            }

            const startedAt = instantFor(
                draft.startedClock,
                entry.startedAt,
                date,
                timezone,
            );
            const endedAt = instantFor(
                draft.endedClock,
                entry.endedAt,
                date,
                timezone,
            );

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

            <div
                ref={container}
                className="overflow-hidden rounded-2xl border border-border bg-card"
            >
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[1040px] table-fixed">
                        <caption className="sr-only">Intervals</caption>
                        <colgroup>
                            <col className="w-[150px]" />
                            <col className="w-[150px]" />
                            <col className="w-[96px]" />
                            <col />
                            <col />
                            <col />
                            <col className="w-[96px]" />
                        </colgroup>
                        <thead className="[--band-end:var(--color-oxford)] [background:radial-gradient(60%_260%_at_0_0,rgb(122_52_173/0.55),transparent_60%),linear-gradient(180deg,#140b2e,var(--band-end))] dark:[--band-end:#0b1122]">
                            <tr className="h-11">
                                <th
                                    scope="col"
                                    className={cn(HEAD_CLASSES, 'text-right')}
                                >
                                    Started
                                </th>
                                <th
                                    scope="col"
                                    className={cn(HEAD_CLASSES, 'text-right')}
                                >
                                    Ended
                                </th>
                                <th
                                    scope="col"
                                    className={cn(HEAD_CLASSES, 'text-right')}
                                >
                                    Total
                                </th>
                                <th scope="col" className={HEAD_CLASSES}>
                                    Project
                                </th>
                                <th scope="col" className={HEAD_CLASSES}>
                                    Task
                                </th>
                                <th scope="col" className={HEAD_CLASSES}>
                                    Reason
                                </th>
                                <th scope="col" className={HEAD_CLASSES}>
                                    <span className="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody className="[&>tr:nth-child(even):not([data-adjusted])]:bg-muted/45 dark:[&>tr:nth-child(even):not([data-adjusted])]:bg-white/[0.025]">
                            {canEdit && editingId === null && (
                                <TimeEntryEditRow
                                    isAddRow
                                    limitToNowIn={limitToNowIn}
                                    draft={addDraft}
                                    projects={projects}
                                    errors={errors}
                                    processing={processing}
                                    startedSuggestion={
                                        suggestedStart || undefined
                                    }
                                    onChange={changeAddDraft}
                                    onCancel={resetAdding}
                                    onConfirm={confirmAdding}
                                />
                            )}

                            {!canEdit && rows.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={7}
                                        className="h-24 text-center text-sm text-muted-foreground"
                                    >
                                        Nothing was tracked on this day.
                                    </td>
                                </tr>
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

                                return entry.id === editingId &&
                                    draft !== null ? (
                                    <TimeEntryEditRow
                                        key={entry.id}
                                        limitToNowIn={limitToNowIn}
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
                        </tbody>
                        {timeline.length > 0 && (
                            <tfoot>
                                <tr className="h-11 border-t border-input bg-thistle/30 text-sm font-extrabold text-foreground dark:bg-white/[0.06]">
                                    <Cell colSpan={2}>Total</Cell>
                                    <Cell className="text-right tabular-nums">
                                        {formatDashboardDuration(
                                            summary.trackedSeconds,
                                        )}
                                    </Cell>
                                    <Cell colSpan={4} />
                                </tr>
                            </tfoot>
                        )}
                    </table>
                </div>
            </div>

            <IntervalErrors errors={errors} repeated />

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

import { router } from '@inertiajs/react';
import { CircleAlertIcon } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import PaginationFooter from '@/components/pagination-footer';
import DeleteTimeEntryDialog from '@/components/time/delete-time-entry-dialog';
import OverwriteTimeDialog from '@/components/time/overwrite-time-dialog';
import {
    CarriedOverReadRow,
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
    CarriedOverRow,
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
    'new_task_title',
    'reason',
    'version',
];

function firstMessage(errors: Readonly<Record<string, string>>): string | null {
    const rank = (key: string): number => {
        const index = ERROR_ORDER.indexOf(key);

        return index === -1 ? ERROR_ORDER.length : index;
    };

    const [first] = Object.keys(errors).sort(
        (left, right) => rank(left) - rank(right),
    );

    return first === undefined ? null : errors[first];
}

function IntervalErrors({
    errors,
}: {
    readonly errors: Readonly<Record<string, string>>;
}) {
    const message = firstMessage(errors);
    const banner = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (message !== null) {
            banner.current?.scrollIntoView({
                behavior: 'smooth',
                block: 'center',
            });
        }
    }, [errors, message]);

    if (message === null) {
        return null;
    }

    return (
        <div
            ref={banner}
            id={INTERVAL_ERRORS_ID}
            role="alert"
            className="flex scroll-mt-24 items-start gap-3 rounded-2xl bg-danger-50 px-3 py-2 text-sm text-danger-700 dark:bg-danger-500/14 dark:text-danger-300"
        >
            <CircleAlertIcon aria-hidden className="mt-0.5 size-4 shrink-0" />
            <div className="flex min-w-0 flex-col gap-0.5">
                <p className="font-semibold">Fix this interval before saving</p>
                <p className="text-pretty">{message}</p>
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
 * The clock an instant shows on the viewed day. The midnight that closes the
 * day reads as 11:59 PM so it still sorts after every other time of the day.
 */
function clockOnDay(instant: string, date: string, timezone: string): string {
    return localDateOf(instant, timezone) === date
        ? formatClock(instant, timezone)
        : LAST_CLOCK_OF_DAY;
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
    if (exact !== null && clockOnDay(exact, date, timezone) === clock) {
        return exact;
    }

    return clockToInstant(clock, date, timezone);
}

/**
 * Closed intervals the new times would overwrite. A running interval is left
 * out on purpose: the server refuses to overwrite it and explains why.
 */
function overlappedBands(
    timeline: readonly TimelineBand[],
    startedAt: string,
    endedAt: string,
    ignoringId: number | null,
): TimelineBand[] {
    const start = Date.parse(startedAt);
    const end = Date.parse(endedAt);

    if (end <= start) {
        return [];
    }

    return timeline.filter(
        (band) =>
            band.id !== ignoringId &&
            Date.parse(band.startedAt) < end &&
            (band.endedAt === null || Date.parse(band.endedAt) > start),
    );
}

/**
 * The free stretch around an interval: from the end of the interval before it
 * to the start of the one after it.
 */
function freeAround(
    entry: EntryRow,
    timeline: readonly TimelineBand[],
    date: string,
    timezone: string,
): { earliest?: string; latest?: string } {
    const others = timeline.filter((band) => band.id !== entry.id);

    const previousEnd = others.reduce<string | null>(
        (latest, band) =>
            band.endedAt !== null &&
            band.endedAt <= entry.startedAt &&
            (latest === null || band.endedAt > latest)
                ? band.endedAt
                : latest,
        null,
    );

    const nextStart = others.reduce<string | null>(
        (earliest, band) =>
            entry.endedAt !== null &&
            band.startedAt >= entry.endedAt &&
            (earliest === null || band.startedAt < earliest)
                ? band.startedAt
                : earliest,
        null,
    );

    return {
        earliest:
            previousEnd === null || localDateOf(previousEnd, timezone) !== date
                ? undefined
                : formatClock(previousEnd, timezone),
        latest:
            nextStart === null
                ? undefined
                : clockOnDay(nextStart, date, timezone),
    };
}

function workedNeighbors(
    rows: readonly Row[],
    index: number,
): { above: EntryRow | null; below: EntryRow | null } {
    const workedAt = (row: Row | undefined): EntryRow | null =>
        row?.kind === 'worked' ? row.entry : null;

    const above =
        rows
            .slice(0, index)
            .reverse()
            .map(workedAt)
            .find((entry) => entry !== null) ?? null;

    const below =
        rows
            .slice(index + 1)
            .map(workedAt)
            .find((entry) => entry !== null) ?? null;

    return { above, below };
}

type PendingOverwrite = {
    readonly conflicts: readonly TimelineBand[];
    readonly proceed: () => void;
};

const LAST_CLOCK_OF_DAY = '23:59';

function freshAddDraft(): EntryDraft {
    return {
        startedClock: '',
        endedClock: '',
        projectId: null,
        taskId: null,
        newTaskTitle: null,
        reason: '',
    };
}

type Props = {
    readonly entries: Paginator<EntryRow>;
    readonly notWorking: readonly GapRow[];
    readonly carriedOver: CarriedOverRow | null;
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
    carriedOver,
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
    const [fillingGap, setFillingGap] = useState<GapRow | null>(null);
    const [pendingOverwrite, setPendingOverwrite] =
        useState<PendingOverwrite | null>(null);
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

    const guardOverwrite = useCallback(
        (
            startedAt: string,
            endedAt: string,
            ignoringId: number | null,
            send: (overwrite: boolean) => void,
        ) => {
            const conflicts = overlappedBands(
                timeline,
                startedAt,
                endedAt,
                ignoringId,
            );

            if (
                conflicts.length === 0 ||
                conflicts.some((band) => band.endedAt === null)
            ) {
                send(false);

                return;
            }

            setPendingOverwrite({
                conflicts,
                proceed: () => {
                    setPendingOverwrite(null);
                    send(true);
                },
            });
        },
        [timeline],
    );

    const startFillingGap = useCallback(
        (gap: GapRow) => {
            setEditingId(null);
            setFillingGap(gap);
            setAddDraft(freshAddDraft());
            setErrors({});
            setDraft({
                startedClock: clockOnDay(gap.startedAt, date, timezone),
                endedClock: clockOnDay(gap.endedAt, date, timezone),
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
            setFillingGap(null);
            setEditingId(entry.id);
            setAddDraft(freshAddDraft());
            setErrors({});
            setDraft({
                startedClock: formatClock(entry.startedAt, timezone),
                endedClock: formatClock(entry.endedAt, timezone),
                projectId:
                    entry.project === null ? null : String(entry.project.id),
                taskId: entry.task === null ? null : String(entry.task.id),
                newTaskTitle: null,
                reason: entry.reason ?? '',
            });
        },
        [timezone],
    );

    const cancelEditing = useCallback(() => {
        setEditingId(null);
        setFillingGap(null);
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

    const storeEntry = useCallback(
        (
            entryDraft: EntryDraft,
            exactStart: string | null,
            exactEnd: string | null,
            onStored: () => void,
        ) => {
            const startedAt = instantFor(
                entryDraft.startedClock,
                exactStart,
                date,
                timezone,
            );
            const endedAt = instantFor(
                entryDraft.endedClock,
                exactEnd,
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

            guardOverwrite(startedAt, endedAt, null, (overwrite) => {
                setProcessing(true);

                router.post(
                    entryRoutes.store.url({ organization }),
                    {
                        date,
                        started_at: startedAt,
                        ended_at: endedAt,
                        project_id:
                            entryDraft.projectId === null
                                ? null
                                : Number(entryDraft.projectId),
                        task_id:
                            entryDraft.taskId === null
                                ? null
                                : Number(entryDraft.taskId),
                        new_task_title: entryDraft.newTaskTitle,
                        reason: entryDraft.reason,
                        overwrite,
                        member: memberId,
                    },
                    {
                        preserveScroll: true,
                        onSuccess: onStored,
                        onError: (received) =>
                            setErrors(received as Record<string, string>),
                        onFinish: () => setProcessing(false),
                    },
                );
            });
        },
        [date, guardOverwrite, memberId, organization, timezone],
    );

    const confirmAdding = useCallback(() => {
        storeEntry(addDraft, lastEnd, null, () => setErrors({}));
    }, [addDraft, lastEnd, storeEntry]);

    const confirmFillingGap = useCallback(() => {
        if (fillingGap === null || draft === null) {
            return;
        }

        storeEntry(draft, fillingGap.startedAt, fillingGap.endedAt, () =>
            cancelEditing(),
        );
    }, [cancelEditing, draft, fillingGap, storeEntry]);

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

            guardOverwrite(startedAt, endedAt, entry.id, (overwrite) => {
                setProcessing(true);

                router.put(
                    entryRoutes.update.url({
                        organization,
                        timeEntry: entry.id,
                    }),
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
                        overwrite,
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
            });
        },
        [
            cancelEditing,
            date,
            draft,
            guardOverwrite,
            memberId,
            organization,
            timezone,
        ],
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
        editing: editingEntry !== null || fillingGap !== null,
        onEditFocused: (entryId) => {
            const entry = tracked.find((row) => row.id === entryId);

            if (entry !== undefined && !entry.isRunning) {
                startEditing(entry);
            }
        },
        onCommit: () => {
            if (editingEntry !== null) {
                confirmEditing(editingEntry);
            } else {
                confirmFillingGap();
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
                            <col className="w-[168px]" />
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
                            {canEdit &&
                                editingId === null &&
                                fillingGap === null && (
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

                            {carriedOver !== null && (
                                <CarriedOverReadRow
                                    row={carriedOver}
                                    date={date}
                                    timezone={timezone}
                                    organization={organization}
                                    memberId={memberId}
                                />
                            )}

                            {!canEdit &&
                                rows.length === 0 &&
                                carriedOver === null && (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="h-24 text-center text-sm text-muted-foreground"
                                        >
                                            Nothing was tracked on this day.
                                        </td>
                                    </tr>
                                )}

                            {rows.map((row, index) => {
                                if (row.kind === 'notWorking') {
                                    const gap = row.gap;

                                    return fillingGap?.startedAt ===
                                        gap.startedAt && draft !== null ? (
                                        <TimeEntryEditRow
                                            key={`gap-${gap.startedAt}`}
                                            limitToNowIn={limitToNowIn}
                                            earliest={clockOnDay(
                                                gap.startedAt,
                                                date,
                                                timezone,
                                            )}
                                            latest={clockOnDay(
                                                gap.endedAt,
                                                date,
                                                timezone,
                                            )}
                                            {...workedNeighbors(rows, index)}
                                            draft={draft}
                                            projects={projects}
                                            errors={errors}
                                            processing={processing}
                                            onChange={changeDraft}
                                            onCancel={cancelEditing}
                                            onConfirm={confirmFillingGap}
                                        />
                                    ) : (
                                        <NotWorkingReadRow
                                            key={`gap-${gap.startedAt}`}
                                            gap={gap}
                                            timezone={timezone}
                                            canEdit={canEdit}
                                            onEdit={() => startFillingGap(gap)}
                                        />
                                    );
                                }

                                const entry = row.entry;

                                return entry.id === editingId &&
                                    draft !== null ? (
                                    <TimeEntryEditRow
                                        key={entry.id}
                                        limitToNowIn={limitToNowIn}
                                        {...freeAround(
                                            entry,
                                            timeline,
                                            date,
                                            timezone,
                                        )}
                                        {...workedNeighbors(rows, index)}
                                        currentProject={entry.project}
                                        currentTask={entry.task}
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

            <PaginationFooter paginator={entries} only={ONLY} />

            {!canEdit && readOnlyReason !== null && (
                <p className="pt-4 text-sm text-muted-foreground">
                    {readOnlyReason}
                </p>
            )}

            <OverwriteTimeDialog
                conflicts={pendingOverwrite?.conflicts ?? []}
                timezone={timezone}
                processing={processing}
                onCancel={() => setPendingOverwrite(null)}
                onConfirm={() => pendingOverwrite?.proceed()}
            />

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

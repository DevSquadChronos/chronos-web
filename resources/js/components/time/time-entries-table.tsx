import { router } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import PaginationFooter from '@/components/pagination-footer';
import {
    NotWorkingReadRow,
    TimeEntryEditRow,
    TimeEntryReadRow,
} from '@/components/time/time-entry-row';
import type { EntryDraft } from '@/components/time/time-entry-row';
import {
    Table,
    TableBody,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { clockToInstant, formatClock } from '@/lib/time-entries';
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
};

export default function TimeEntriesTable({
    entries,
    notWorking,
    projects,
    organization,
    date,
    timezone,
    highlightedEntryId,
}: Props) {
    const [editingId, setEditingId] = useState<number | null>(null);
    const [draft, setDraft] = useState<EntryDraft | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const container = useRef<HTMLDivElement>(null);

    const rows = useMemo<Row[]>(() => {
        const merged: Row[] = [
            ...notWorking.map((gap): Row => ({ kind: 'notWorking', gap })),
            ...entries.data.map((entry): Row => ({ kind: 'worked', entry })),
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
    }, [entries.data, notWorking]);

    const startEditing = useCallback(
        (entry: EntryRow) => {
            setEditingId(entry.id);
            setErrors({});
            setDraft({
                startedClock: formatClock(entry.startedAt, timezone),
                endedClock: formatClock(entry.endedAt, timezone),
                projectId: String(entry.project.id),
                taskId: entry.task === null ? null : String(entry.task.id),
                reason: '',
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
                    reason: draft.reason,
                    version: entry.version,
                },
                {
                    preserveScroll: true,
                    onSuccess: () => cancelEditing(),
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
        [cancelEditing, date, draft, organization, timezone],
    );

    useEffect(() => {
        if (highlightedEntryId === null || container.current === null) {
            return;
        }

        container.current
            .querySelector(`[data-entry-id="${highlightedEntryId}"]`)
            ?.scrollIntoView({ block: 'center' });
    }, [highlightedEntryId]);

    return (
        <div ref={container} className="w-full">
            <div className="overflow-x-auto">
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
                                    onEdit={() => startEditing(entry)}
                                />
                            );
                        })}
                    </TableBody>
                </Table>
            </div>

            <PaginationFooter paginator={entries} only={ONLY} />
        </div>
    );
}

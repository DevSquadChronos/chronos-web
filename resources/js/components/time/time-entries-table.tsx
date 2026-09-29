import { useEffect, useMemo, useRef } from 'react';
import PaginationFooter from '@/components/pagination-footer';
import {
    NotWorkingReadRow,
    TimeEntryReadRow,
} from '@/components/time/time-entry-row';
import {
    Table,
    TableBody,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { Paginator } from '@/types/pagination';
import type {
    NotWorkingRow as GapRow,
    TimeEntryRow as EntryRow,
} from '@/types/time-entries';

type Props = {
    readonly entries: Paginator<EntryRow>;
    readonly notWorking: readonly GapRow[];
    readonly timezone: string;
    readonly highlightedEntryId: number | null;
};

const ONLY = ['entries', 'notWorking'];

type Row =
    | { readonly kind: 'worked'; readonly entry: EntryRow }
    | { readonly kind: 'notWorking'; readonly gap: GapRow };

function startOf(row: Row): string {
    return row.kind === 'worked' ? row.entry.startedAt : row.gap.startedAt;
}

export default function TimeEntriesTable({
    entries,
    notWorking,
    timezone,
    highlightedEntryId,
}: Props) {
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
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.length === 0 && (
                            <TableEmpty colSpan={5}>
                                Nothing was tracked on this day.
                            </TableEmpty>
                        )}

                        {rows.map((row) =>
                            row.kind === 'worked' ? (
                                <TimeEntryReadRow
                                    key={`entry-${row.entry.id}`}
                                    entry={row.entry}
                                    timezone={timezone}
                                    highlighted={
                                        row.entry.id === highlightedEntryId
                                    }
                                />
                            ) : (
                                <NotWorkingReadRow
                                    key={`gap-${row.gap.startedAt}`}
                                    gap={row.gap}
                                    timezone={timezone}
                                />
                            ),
                        )}
                    </TableBody>
                </Table>
            </div>

            <PaginationFooter paginator={entries} only={ONLY} />
        </div>
    );
}

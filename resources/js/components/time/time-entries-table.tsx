import { useEffect, useRef } from 'react';
import { TimeEntryReadRow } from '@/components/time/time-entry-row';
import {
    Table,
    TableBody,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { TimeEntryRow as EntryRow } from '@/types/time-entries';

type Props = {
    readonly entries: readonly EntryRow[];
    readonly timezone: string;
    readonly highlightedEntryId: number | null;
};

export default function TimeEntriesTable({
    entries,
    timezone,
    highlightedEntryId,
}: Props) {
    const container = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (highlightedEntryId === null || container.current === null) {
            return;
        }

        container.current
            .querySelector(`[data-entry-id="${highlightedEntryId}"]`)
            ?.scrollIntoView({ block: 'center' });
    }, [highlightedEntryId]);

    return (
        <div ref={container} className="w-full overflow-x-auto">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead className="text-right">
                            Time Started
                        </TableHead>
                        <TableHead className="text-right">Time Ended</TableHead>
                        <TableHead className="text-right">Total Time</TableHead>
                        <TableHead>Project</TableHead>
                        <TableHead>Task</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {entries.length === 0 && (
                        <TableEmpty colSpan={5}>
                            Nothing was tracked on this day.
                        </TableEmpty>
                    )}

                    {entries.map((entry) => (
                        <TimeEntryReadRow
                            key={entry.id}
                            entry={entry}
                            timezone={timezone}
                            highlighted={entry.id === highlightedEntryId}
                        />
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}

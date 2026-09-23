import { TableCell, TableRow } from '@/components/ui/table';
import { formatClock, formatDuration } from '@/lib/time-entries';
import { cn } from '@/lib/utils';
import type { TimeEntryRow as EntryRow } from '@/types/time-entries';

type Props = {
    readonly entry: EntryRow;
    readonly timezone: string;
    readonly highlighted: boolean;
};

export function TimeEntryReadRow({ entry, timezone, highlighted }: Props) {
    return (
        <TableRow
            data-entry-id={entry.id}
            className={cn(
                highlighted && 'ring-2 ring-indigo-500 ring-inset',
                entry.isRunning && 'text-slate-400 dark:text-slate-500',
            )}
        >
            <TableCell className="text-right tabular-nums">
                {formatClock(entry.startedAt, timezone)}
            </TableCell>
            <TableCell className="text-right tabular-nums">
                {entry.isRunning
                    ? 'Running'
                    : formatClock(entry.endedAt, timezone)}
            </TableCell>
            <TableCell className="text-right tabular-nums">
                {entry.isRunning ? '—' : formatDuration(entry.trackedSeconds)}
            </TableCell>
            <TableCell>{entry.project.name}</TableCell>
            <TableCell>{entry.task?.title ?? '—'}</TableCell>
        </TableRow>
    );
}

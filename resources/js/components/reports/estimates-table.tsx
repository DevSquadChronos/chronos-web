import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type {
    EstimateGroup,
    EstimateRow,
    EstimatesTotal,
} from '@/types/reports';

export const GROUP_COLUMN_LABELS: Record<EstimateGroup, string> = {
    sprint: 'Sprint',
    epic: 'Epic',
    task: 'Task',
};

export function formatHours(seconds: number): string {
    const minutes = Math.round(Math.abs(seconds) / 60);

    return `${Math.floor(minutes / 60)}h ${String(minutes % 60).padStart(2, '0')}m`;
}

function formatDifference(seconds: number): string {
    if (Math.round(seconds / 60) === 0) {
        return '0h 00m';
    }

    return `${seconds < 0 ? '−' : '+'}${formatHours(seconds)}`;
}

function AccuracyBadge({ row }: { readonly row: EstimateRow }) {
    if (row.accuracy === 'on_plan') {
        return <Badge variant="green">On plan</Badge>;
    }

    return row.accuracy === 'over' ? (
        <Badge variant="amber">{row.deviation}% over</Badge>
    ) : (
        <Badge variant="cyan">{-row.deviation}% under</Badge>
    );
}

type Props = {
    readonly group: EstimateGroup;
    readonly rows: EstimateRow[];
    readonly total: EstimatesTotal;
};

export default function EstimatesTable({ group, rows, total }: Props) {
    const isTask = group === 'task';
    const numeric = 'text-right font-mono tabular-nums';

    return (
        <Table className="min-w-[760px]">
            <TableHeader>
                <TableRow>
                    <TableHead>{GROUP_COLUMN_LABELS[group]}</TableHead>
                    <TableHead className={isTask ? undefined : 'text-right'}>
                        {isTask ? 'Project' : 'Tasks'}
                    </TableHead>
                    <TableHead className="text-right">Points</TableHead>
                    <TableHead className="text-right">Estimated</TableHead>
                    <TableHead className="text-right">Tracked</TableHead>
                    <TableHead className="text-right">Difference</TableHead>
                    <TableHead>Accuracy</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.map((row) => (
                    <TableRow key={row.key || `none-${group}`}>
                        <TableCell className="font-medium text-foreground">
                            {row.taskKey !== null && (
                                <span className="mr-2 font-mono text-xs text-muted-foreground">
                                    {row.taskKey}
                                </span>
                            )}
                            {row.label}
                        </TableCell>
                        <TableCell className={isTask ? undefined : numeric}>
                            {isTask ? row.project?.name : row.taskCount}
                        </TableCell>
                        <TableCell className={numeric}>{row.points}</TableCell>
                        <TableCell className={numeric}>
                            {formatHours(row.estimatedSeconds)}
                        </TableCell>
                        <TableCell
                            className={`${numeric} font-semibold text-foreground`}
                        >
                            {formatHours(row.trackedSeconds)}
                        </TableCell>
                        <TableCell className={numeric}>
                            {formatDifference(row.differenceSeconds)}
                        </TableCell>
                        <TableCell>
                            <AccuracyBadge row={row} />
                        </TableCell>
                    </TableRow>
                ))}
                <TableRow className="font-semibold text-foreground">
                    <TableCell>Total</TableCell>
                    <TableCell className={isTask ? undefined : numeric}>
                        {isTask ? '' : total.taskCount}
                    </TableCell>
                    <TableCell className={numeric}>{total.points}</TableCell>
                    <TableCell className={numeric}>
                        {formatHours(total.estimatedSeconds)}
                    </TableCell>
                    <TableCell className={numeric}>
                        {formatHours(total.trackedSeconds)}
                    </TableCell>
                    <TableCell className={numeric}>
                        {formatDifference(total.differenceSeconds)}
                    </TableCell>
                    <TableCell>
                        {total.percentOfEstimate}% of estimate
                    </TableCell>
                </TableRow>
            </TableBody>
        </Table>
    );
}

import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { phaseLabels } from '@/lib/time-doctor';
import type { TimeDoctorImportSummaryRow } from '@/types/time-doctor';

type Props = {
    readonly rows: readonly TimeDoctorImportSummaryRow[];
};

export default function TimeDoctorImportCounts({ rows }: Props) {
    return (
        <Table>
            <TableHeader>
                <TableRow>
                    <TableHead>Entity</TableHead>
                    <TableHead className="text-right">Created</TableHead>
                    <TableHead className="text-right">Updated</TableHead>
                    <TableHead className="text-right">Skipped</TableHead>
                    <TableHead className="text-right">Failed</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.map((row) => (
                    <TableRow key={row.phase}>
                        <TableCell className="font-medium">
                            {phaseLabels[row.phase]}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                            {row.created.toLocaleString()}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                            {row.updated.toLocaleString()}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                            {row.skipped.toLocaleString()}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">
                            {row.failed.toLocaleString()}
                        </TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}

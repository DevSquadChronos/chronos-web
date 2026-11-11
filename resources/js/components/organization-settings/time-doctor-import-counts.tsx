import {
    BAND_CELL,
    BAND_HEAD,
    BAND_ROW,
    BAND_TABLE_CARD,
    BAND_TBODY,
    BAND_THEAD,
} from '@/lib/band-table';
import { entityLabels } from '@/lib/time-doctor';
import { cn } from '@/lib/utils';
import type { TimeDoctorImportSummaryRow } from '@/types/time-doctor';

type Props = {
    readonly rows: readonly TimeDoctorImportSummaryRow[];
};

const NUMBER_CELL = cn(BAND_CELL, 'text-right tabular-nums');

export default function TimeDoctorImportCounts({ rows }: Props) {
    return (
        <div className={BAND_TABLE_CARD}>
            <div className="overflow-x-auto">
                <table className="w-full min-w-[520px]">
                    <caption className="sr-only">Import counts</caption>
                    <thead className={BAND_THEAD}>
                        <tr className="h-11">
                            <th scope="col" className={BAND_HEAD}>
                                Entity
                            </th>
                            <th
                                scope="col"
                                className={cn(BAND_HEAD, 'text-right')}
                            >
                                Created
                            </th>
                            <th
                                scope="col"
                                className={cn(BAND_HEAD, 'text-right')}
                            >
                                Updated
                            </th>
                            <th
                                scope="col"
                                className={cn(BAND_HEAD, 'text-right')}
                            >
                                Skipped
                            </th>
                            <th
                                scope="col"
                                className={cn(BAND_HEAD, 'text-right')}
                            >
                                Failed
                            </th>
                        </tr>
                    </thead>
                    <tbody className={BAND_TBODY}>
                        {rows.map((row) => (
                            <tr key={row.entity} className={BAND_ROW}>
                                <td className={BAND_CELL}>
                                    {entityLabels[row.entity]}
                                </td>
                                <td className={NUMBER_CELL}>
                                    {row.created.toLocaleString()}
                                </td>
                                <td className={NUMBER_CELL}>
                                    {row.updated.toLocaleString()}
                                </td>
                                <td className={NUMBER_CELL}>
                                    {row.skipped.toLocaleString()}
                                </td>
                                <td className={NUMBER_CELL}>
                                    {row.failed.toLocaleString()}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

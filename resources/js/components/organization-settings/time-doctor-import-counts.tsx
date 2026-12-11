import { useTranslation } from 'react-i18next';
import {
    BAND_CELL,
    BAND_HEAD,
    BAND_ROW,
    BAND_TABLE_CARD,
    BAND_TBODY,
    BAND_THEAD,
} from '@/lib/band-table';
import { useFormat } from '@/lib/format';
import { entityLabels } from '@/lib/time-doctor';
import { cn } from '@/lib/utils';
import type { TimeDoctorImportSummaryRow } from '@/types/time-doctor';

type Props = {
    readonly rows: readonly TimeDoctorImportSummaryRow[];
};

const NUMBER_CELL = cn(BAND_CELL, 'text-right tabular-nums');

export default function TimeDoctorImportCounts({ rows }: Props) {
    const { t } = useTranslation();
    const { number } = useFormat();

    return (
        <div className={BAND_TABLE_CARD}>
            <div className="overflow-x-auto">
                <table className="w-full min-w-[520px]">
                    <caption className="sr-only">{t('Import counts')}</caption>
                    <thead className={BAND_THEAD}>
                        <tr className="h-11">
                            <th scope="col" className={BAND_HEAD}>
                                {t('Entity')}
                            </th>
                            <th
                                scope="col"
                                className={cn(BAND_HEAD, 'text-right')}
                            >
                                {t('Created', { context: 'count' })}
                            </th>
                            <th
                                scope="col"
                                className={cn(BAND_HEAD, 'text-right')}
                            >
                                {t('Updated')}
                            </th>
                            <th
                                scope="col"
                                className={cn(BAND_HEAD, 'text-right')}
                            >
                                {t('Skipped')}
                            </th>
                            <th
                                scope="col"
                                className={cn(BAND_HEAD, 'text-right')}
                            >
                                {t('Failed')}
                            </th>
                        </tr>
                    </thead>
                    <tbody className={BAND_TBODY}>
                        {rows.map((row) => (
                            <tr key={row.entity} className={BAND_ROW}>
                                <td className={BAND_CELL}>
                                    {t(entityLabels[row.entity])}
                                </td>
                                <td className={NUMBER_CELL}>
                                    {number(row.created)}
                                </td>
                                <td className={NUMBER_CELL}>
                                    {number(row.updated)}
                                </td>
                                <td className={NUMBER_CELL}>
                                    {number(row.skipped)}
                                </td>
                                <td className={NUMBER_CELL}>
                                    {number(row.failed)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

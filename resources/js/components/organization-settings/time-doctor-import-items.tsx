import { useTranslation } from 'react-i18next';
import {
    BAND_CELL,
    BAND_HEAD,
    BAND_ROW,
    BAND_TABLE_CARD,
    BAND_TBODY,
    BAND_THEAD,
} from '@/lib/band-table';
import { dateTimeFormat } from '@/lib/date-time-format';
import { useFormat } from '@/lib/format';
import { entityLabels } from '@/lib/time-doctor';
import { cn } from '@/lib/utils';
import type {
    TimeDoctorImportRecordList,
    TimeDoctorImportRecord,
} from '@/types/time-doctor';

type Props = {
    readonly title: string;
    readonly list: TimeDoctorImportRecordList;
};

function recordLabel(item: TimeDoctorImportRecord, locale: string): string {
    const parts: string[] = [];

    if (item.name !== undefined) {
        parts.push(
            item.email === undefined
                ? item.name
                : `${item.name} <${item.email}>`,
        );
    } else if (item.email !== undefined) {
        parts.push(item.email);
    }

    if (item.startedAt !== undefined) {
        parts.push(
            dateTimeFormat(locale, {
                dateStyle: 'medium',
                timeStyle: 'short',
            }).format(new Date(item.startedAt)),
        );
    }

    if (item.projectName != null) {
        parts.push(
            item.taskName == null
                ? item.projectName
                : `${item.projectName} / ${item.taskName}`,
        );
    }

    if (item.startsOn !== undefined && item.endsOn !== undefined) {
        parts.push(`${item.startsOn} – ${item.endsOn}`);
    }

    return parts.join(' · ');
}

export default function TimeDoctorImportItems({ title, list }: Props) {
    const { t } = useTranslation();
    const { number, locale } = useFormat();

    if (list.total === 0) {
        return null;
    }

    const hidden = list.total - list.items.length;

    return (
        <details className="group">
            <summary className="cursor-pointer py-2 text-sm font-medium">
                {title} ({number(list.total)})
            </summary>

            <div className={cn(BAND_TABLE_CARD, 'mt-2')}>
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[640px]">
                        <caption className="sr-only">
                            {t('{{title}} records', { title })}
                        </caption>
                        <thead className={BAND_THEAD}>
                            <tr className="h-11">
                                <th scope="col" className={BAND_HEAD}>
                                    {t('Entity')}
                                </th>
                                <th scope="col" className={BAND_HEAD}>
                                    {t('Time Doctor record')}
                                </th>
                                <th scope="col" className={BAND_HEAD}>
                                    {t('Reason')}
                                </th>
                            </tr>
                        </thead>
                        <tbody className={BAND_TBODY}>
                            {list.items.map((item, index) => (
                                <tr
                                    key={`${item.externalId}-${index}`}
                                    className={BAND_ROW}
                                >
                                    <td className={BAND_CELL}>
                                        {t(entityLabels[item.entity])}
                                    </td>
                                    <td
                                        className={cn(
                                            BAND_CELL,
                                            'whitespace-normal',
                                        )}
                                    >
                                        <div className="break-words">
                                            {recordLabel(item, locale) || '—'}
                                        </div>
                                        {item.externalId !== '' && (
                                            <div className="text-xs break-all text-muted-foreground">
                                                {item.externalId}
                                            </div>
                                        )}
                                    </td>
                                    <td
                                        className={cn(
                                            BAND_CELL,
                                            'whitespace-normal text-muted-foreground',
                                        )}
                                    >
                                        {item.reason}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>

            {hidden > 0 && (
                <p className="pt-4 text-sm text-muted-foreground">
                    {t('Showing {{shown}} of {{total}}', {
                        shown: number(list.items.length),
                        total: number(list.total),
                    })}
                </p>
            )}
        </details>
    );
}

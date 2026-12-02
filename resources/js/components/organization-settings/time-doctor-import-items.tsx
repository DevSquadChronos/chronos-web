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
import type {
    TimeDoctorImportRecordList,
    TimeDoctorImportRecord,
} from '@/types/time-doctor';

type Props = {
    readonly title: string;
    readonly list: TimeDoctorImportRecordList;
};

const dateTimeFormat = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
});

function recordLabel(item: TimeDoctorImportRecord): string {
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
        parts.push(dateTimeFormat.format(new Date(item.startedAt)));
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
    if (list.total === 0) {
        return null;
    }

    const hidden = list.total - list.items.length;

    return (
        <details className="group">
            <summary className="cursor-pointer py-2 text-sm font-medium">
                {title} ({list.total.toLocaleString()})
            </summary>

            <div className={cn(BAND_TABLE_CARD, 'mt-2')}>
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[640px]">
                        <caption className="sr-only">{title} records</caption>
                        <thead className={BAND_THEAD}>
                            <tr className="h-11">
                                <th scope="col" className={BAND_HEAD}>
                                    Entity
                                </th>
                                <th scope="col" className={BAND_HEAD}>
                                    Time Doctor record
                                </th>
                                <th scope="col" className={BAND_HEAD}>
                                    Reason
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
                                        {entityLabels[item.entity]}
                                    </td>
                                    <td
                                        className={cn(
                                            BAND_CELL,
                                            'whitespace-normal',
                                        )}
                                    >
                                        <div className="break-words">
                                            {recordLabel(item) || '—'}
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
                    Showing {list.items.length.toLocaleString()} of{' '}
                    {list.total.toLocaleString()}
                </p>
            )}
        </details>
    );
}

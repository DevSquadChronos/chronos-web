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
    TimeDoctorImportItemList,
    TimeDoctorImportItemRow,
} from '@/types/time-doctor';

type Props = {
    readonly title: string;
    readonly list: TimeDoctorImportItemList;
};

const dateTimeFormat = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
});

function recordLabel(item: TimeDoctorImportItemRow): string {
    const parts: string[] = [];

    if (item.name !== null) {
        parts.push(
            item.email === null ? item.name : `${item.name} <${item.email}>`,
        );
    } else if (item.email !== null) {
        parts.push(item.email);
    }

    if (item.startedAt !== null) {
        parts.push(dateTimeFormat.format(new Date(item.startedAt)));
    }

    if (item.projectName !== null) {
        parts.push(
            item.taskName === null
                ? item.projectName
                : `${item.projectName} / ${item.taskName}`,
        );
    }

    if (item.startsOn !== null && item.endsOn !== null) {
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
                            {list.items.map((item) => (
                                <tr key={item.id} className={BAND_ROW}>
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
                                        {item.externalId !== null && (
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

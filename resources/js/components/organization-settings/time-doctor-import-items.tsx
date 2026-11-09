import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { entityLabels } from '@/lib/time-doctor';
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
        <details className="group rounded-lg border">
            <summary className="cursor-pointer px-4 py-3 text-sm font-medium">
                {title} ({list.total})
            </summary>

            <div className="border-t">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Entity</TableHead>
                            <TableHead>Time Doctor record</TableHead>
                            <TableHead>Reason</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {list.items.map((item) => (
                            <TableRow key={item.id}>
                                <TableCell className="align-top whitespace-nowrap">
                                    {entityLabels[item.entity]}
                                </TableCell>
                                <TableCell className="align-top whitespace-normal">
                                    <div className="break-words">
                                        {recordLabel(item) || '—'}
                                    </div>
                                    {item.externalId !== null && (
                                        <div className="text-xs break-all text-muted-foreground">
                                            {item.externalId}
                                        </div>
                                    )}
                                </TableCell>
                                <TableCell className="align-top whitespace-normal">
                                    {item.reason}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>

                {hidden > 0 && (
                    <p className="border-t px-4 py-3 text-sm text-muted-foreground">
                        and {hidden.toLocaleString()} more
                    </p>
                )}
            </div>
        </details>
    );
}

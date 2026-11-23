import type { ReactNode } from 'react';
import SecurityEventRow, {
    SECURITY_COLUMNS,
} from '@/components/security/security-event-row';
import {
    Table,
    TableBody,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { SecurityEventRow as SecurityEvent } from '@/types/security';

type Props = {
    readonly events: SecurityEvent[];
    readonly organization: string;
    readonly timezone: string;
    readonly empty: ReactNode;
    readonly footer?: ReactNode;
};

export default function SecurityEventsTable({
    events,
    organization,
    timezone,
    empty,
    footer,
}: Props) {
    return (
        <Table className="min-w-[950px] table-fixed" footer={footer}>
            <caption className="sr-only">Security events</caption>
            <colgroup>
                <col className="w-[48px]" />
                <col className="w-[130px]" />
                <col className="w-[100px]" />
                <col className="w-[130px]" />
                <col />
                <col className="w-[22%]" />
                <col className="w-[110px]" />
                <col className="w-[56px]" />
            </colgroup>
            <TableHeader>
                <TableRow>
                    <TableHead>
                        <span className="sr-only">Details</span>
                    </TableHead>
                    <TableHead>Time</TableHead>
                    <TableHead>Severity</TableHead>
                    <TableHead>Type</TableHead>
                    <TableHead>Event</TableHead>
                    <TableHead>Person</TableHead>
                    <TableHead>Status</TableHead>
                    <TableHead>
                        <span className="sr-only">Actions</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {events.map((event) => (
                    <SecurityEventRow
                        key={event.id}
                        event={event}
                        organization={organization}
                        timezone={timezone}
                    />
                ))}
                {events.length === 0 && (
                    <tr>
                        <td colSpan={SECURITY_COLUMNS} className="p-0">
                            {empty}
                        </td>
                    </tr>
                )}
            </TableBody>
        </Table>
    );
}

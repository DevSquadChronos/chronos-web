import type { ReactNode } from 'react';
import AlertRow from '@/components/alerts/alert-row';
import {
    Table,
    TableBody,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { AlertRow as Alert } from '@/types/alerts';

type Props = {
    readonly alerts: Alert[];
    readonly organization: string;
    readonly query: Record<string, string>;
    readonly onDelete: (alert: Alert) => void;
    readonly empty?: ReactNode;
    readonly body?: ReactNode;
    readonly footer?: ReactNode;
};

export default function AlertsTable({
    alerts,
    organization,
    query,
    onDelete,
    empty,
    body,
    footer,
}: Props) {
    const showEmpty = body === undefined && alerts.length === 0;

    return (
        <Table
            className="min-w-[950px] table-fixed"
            aria-busy={body === undefined ? undefined : true}
            footer={body === undefined ? footer : undefined}
        >
            <caption className="sr-only">Alerts</caption>
            <colgroup>
                <col className="w-[31%]" />
                <col className="w-[190px]" />
                <col className="w-[28%]" />
                <col className="w-[20%]" />
                <col className="w-[88px]" />
                <col className="w-[68px]" />
            </colgroup>
            <TableHeader>
                <TableRow>
                    <TableHead>Alert</TableHead>
                    <TableHead>Type</TableHead>
                    <TableHead>Applies to</TableHead>
                    <TableHead>Notifies</TableHead>
                    <TableHead>Active</TableHead>
                    <TableHead>
                        <span className="sr-only">Actions</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {body}
                {body === undefined &&
                    alerts.map((alert) => (
                        <AlertRow
                            key={alert.id}
                            alert={alert}
                            organization={organization}
                            query={query}
                            onDelete={onDelete}
                        />
                    ))}
                {showEmpty && (
                    <tr>
                        <td colSpan={6} className="p-0">
                            {empty}
                        </td>
                    </tr>
                )}
            </TableBody>
        </Table>
    );
}

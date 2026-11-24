import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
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
    const { t } = useTranslation();
    const showEmpty = body === undefined && alerts.length === 0;

    return (
        <Table
            className="min-w-[1000px] table-fixed"
            aria-busy={body === undefined ? undefined : true}
            footer={body === undefined ? footer : undefined}
        >
            <caption className="sr-only">{t('alerts.labels.alerts')}</caption>
            <colgroup>
                <col className="w-[31%]" />
                <col className="w-[240px]" />
                <col className="w-[28%]" />
                <col className="w-[20%]" />
                <col className="w-[88px]" />
                <col className="w-[68px]" />
            </colgroup>
            <TableHeader>
                <TableRow>
                    <TableHead>{t('alerts.labels.alert')}</TableHead>
                    <TableHead>{t('alerts.labels.type')}</TableHead>
                    <TableHead>{t('alerts.labels.appliesTo')}</TableHead>
                    <TableHead>{t('alerts.labels.notifies')}</TableHead>
                    <TableHead>{t('alerts.labels.active')}</TableHead>
                    <TableHead>
                        <span className="sr-only">{t('common.actions')}</span>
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

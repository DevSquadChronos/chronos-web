import type { ReactNode } from 'react';
import AlertRow from '@/components/alerts/alert-row';
import { cn } from '@/lib/utils';
import type { AlertRow as Alert } from '@/types/alerts';

const HEAD_CLASSES =
    'px-3 text-left text-xs font-bold tracking-[0.08em] whitespace-nowrap text-white uppercase first:pl-6 last:pr-6';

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
        <div className="overflow-hidden rounded-2xl border border-border bg-card">
            <div className="overflow-x-auto">
                <table
                    className="w-full min-w-[950px] table-fixed"
                    aria-busy={body === undefined ? undefined : true}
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
                    <thead className="[--band-end:var(--color-oxford)] [background:radial-gradient(60%_260%_at_0_0,rgb(122_52_173/0.55),transparent_60%),linear-gradient(180deg,#140b2e,var(--band-end))] dark:[--band-end:#0b1122]">
                        <tr className="h-11">
                            <th scope="col" className={HEAD_CLASSES}>
                                Alert
                            </th>
                            <th scope="col" className={HEAD_CLASSES}>
                                Type
                            </th>
                            <th scope="col" className={HEAD_CLASSES}>
                                Applies to
                            </th>
                            <th scope="col" className={HEAD_CLASSES}>
                                Notifies
                            </th>
                            <th scope="col" className={HEAD_CLASSES}>
                                Active
                            </th>
                            <th scope="col" className={HEAD_CLASSES}>
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody
                        className={cn(
                            body === undefined &&
                                '[&>tr:nth-child(even)]:bg-muted/45 dark:[&>tr:nth-child(even)]:bg-white/[0.025]',
                        )}
                    >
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
                    </tbody>
                </table>
            </div>
            {body === undefined && footer}
        </div>
    );
}

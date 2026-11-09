import type { ReactNode } from 'react';
import AlertRow, { HIDE_BELOW_MD_CLASSES } from '@/components/alerts/alert-row';
import { cn } from '@/lib/utils';
import type { AlertRow as Alert } from '@/types/alerts';

const HEAD_CLASSES =
    'px-3 text-left text-xs font-bold tracking-[0.08em] whitespace-nowrap text-white uppercase first:pl-6 last:pr-6';

const HIDDEN_HEAD_CLASSES = cn(HEAD_CLASSES, HIDE_BELOW_MD_CLASSES);

type Props = {
    readonly alerts: Alert[];
    readonly organization: string;
    readonly query: Record<string, string>;
    readonly onDelete: (alert: Alert) => void;
    readonly empty?: ReactNode;
    readonly body?: ReactNode;
};

export default function AlertsTable({
    alerts,
    organization,
    query,
    onDelete,
    empty,
    body,
}: Props) {
    const showEmpty = body === undefined && alerts.length === 0;

    return (
        <div className="overflow-hidden rounded-2xl border border-border bg-card">
            <div className="overflow-x-auto">
                <table
                    className="w-full table-fixed md:min-w-[980px]"
                    aria-busy={body === undefined ? undefined : true}
                >
                    <caption className="sr-only">Alerts</caption>
                    <colgroup>
                        <col className="md:w-[30%]" />
                        <col className="hidden w-[190px] md:table-column" />
                        <col className="hidden md:table-column md:w-[28%]" />
                        <col className="hidden md:table-column md:w-[20%]" />
                        <col className="w-[88px]" />
                        <col className="w-[68px]" />
                    </colgroup>
                    <thead className="[--band-end:var(--color-oxford)] [background:radial-gradient(60%_260%_at_0_0,rgb(122_52_173/0.55),transparent_60%),linear-gradient(180deg,#140b2e,var(--band-end))] dark:[--band-end:#0b1122]">
                        <tr className="h-11">
                            <th scope="col" className={HEAD_CLASSES}>
                                Alert
                            </th>
                            <th scope="col" className={HIDDEN_HEAD_CLASSES}>
                                Type
                            </th>
                            <th scope="col" className={HIDDEN_HEAD_CLASSES}>
                                Applies to
                            </th>
                            <th scope="col" className={HIDDEN_HEAD_CLASSES}>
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
        </div>
    );
}

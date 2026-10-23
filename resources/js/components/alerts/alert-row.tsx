import { Clock, Gauge, Hourglass } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Switch } from '@/components/ui/switch';
import type { AlertRow as Alert, AlertTypeValue } from '@/types/alerts';

const TYPE_ICONS: Record<AlertTypeValue, LucideIcon> = {
    hourly: Clock,
    estimate: Gauge,
    idle: Hourglass,
};

export const ALERT_CELL_CLASSES = 'px-3 py-3 align-middle first:pl-6 last:pr-6';

function TwoLine({
    title,
    meta,
}: {
    readonly title: string;
    readonly meta: string;
}) {
    return (
        <div className="flex min-w-0 flex-col gap-0.5">
            <span className="truncate text-sm/5 font-semibold text-foreground">
                {title}
            </span>
            <span className="truncate text-[13px]/[18px] font-medium text-muted-foreground">
                {meta}
            </span>
        </div>
    );
}

export default function AlertRow({ alert }: { readonly alert: Alert }) {
    const TypeIcon = TYPE_ICONS[alert.type];

    return (
        <tr className="h-[68px] border-t border-divider text-[13px]/[18px] font-medium text-body first:border-t-0">
            <td className={ALERT_CELL_CLASSES}>
                <TwoLine title={alert.name} meta={alert.triggerSummary} />
            </td>
            <td className={ALERT_CELL_CLASSES}>
                <Badge variant="tint">
                    <TypeIcon aria-hidden="true" />
                    {alert.typeLabel}
                </Badge>
            </td>
            <td className={ALERT_CELL_CLASSES}>
                <TwoLine
                    title={alert.projectsLabel}
                    meta={`${alert.peopleLabel} · ${alert.reachLabel}`}
                />
            </td>
            <td className={ALERT_CELL_CLASSES}>
                <span className="block truncate">{alert.notifiesLabel}</span>
            </td>
            <td className={ALERT_CELL_CLASSES}>
                <Switch
                    checked={alert.active}
                    disabled
                    aria-label={`${alert.name} is ${alert.active ? 'active' : 'paused'}`}
                    className="h-4 w-7 [&>span]:size-3"
                />
            </td>
            <td className={ALERT_CELL_CLASSES} />
        </tr>
    );
}

import { Link } from '@inertiajs/react';
import { Clock, Gauge, Hourglass } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Switch } from '@/components/ui/switch';
import { SHEET_VISIT } from '@/lib/alerts';
import { edit as alertsEdit } from '@/routes/alerts';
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

type Props = {
    readonly alert: Alert;
    readonly organization: string;
    readonly query: Record<string, string>;
};

export default function AlertRow({ alert, organization, query }: Props) {
    const TypeIcon = TYPE_ICONS[alert.type];

    return (
        <tr className="relative h-[68px] border-t border-divider text-[13px]/[18px] font-medium text-body transition-colors first:border-t-0 focus-within:bg-accent/60 hover:bg-accent/60">
            <td className={ALERT_CELL_CLASSES}>
                <Link
                    href={
                        alertsEdit({ organization, alert: alert.id }, { query })
                            .url
                    }
                    {...SHEET_VISIT}
                    className="block rounded-sm after:absolute after:inset-0 after:content-[''] focus-visible:outline-none focus-visible:after:rounded-sm focus-visible:after:ring-2 focus-visible:after:ring-ring focus-visible:after:ring-inset"
                >
                    <TwoLine title={alert.name} meta={alert.triggerSummary} />
                </Link>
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
            <td className={`${ALERT_CELL_CLASSES} relative z-10`}>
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

import { Link, router } from '@inertiajs/react';
import {
    Clock,
    Copy,
    Gauge,
    Hourglass,
    MoreHorizontal,
    Pause,
    Pencil,
    Play,
    Trash2,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Switch } from '@/components/ui/switch';
import { SHEET_VISIT, alertActionVisit } from '@/lib/alerts';
import { edit as alertsEdit, duplicate, pause, resume } from '@/routes/alerts';
import type {
    AlertRow as Alert,
    AlertTypeValue,
    AlertsPageProps,
} from '@/types/alerts';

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
    readonly onDelete: (alert: Alert) => void;
};

export default function AlertRow({
    alert,
    organization,
    query,
    onDelete,
}: Props) {
    const TypeIcon = TYPE_ICONS[alert.type];
    const editUrl = alertsEdit(
        { organization, alert: alert.id },
        { query },
    ).url;

    const setActive = (next: boolean) =>
        router
            .optimistic<AlertsPageProps>((props) => ({
                alerts: {
                    ...props.alerts,
                    data: props.alerts.data.map((row) =>
                        row.id === alert.id ? { ...row, active: next } : row,
                    ),
                },
                counts: {
                    ...props.counts,
                    active: props.counts.active + (next ? 1 : -1),
                    paused: props.counts.paused + (next ? -1 : 1),
                },
            }))
            .post(
                (next ? resume : pause)({ organization, alert: alert.id }).url,
                {},
                alertActionVisit(alert.name),
            );

    const duplicateAlert = () =>
        router.post(
            duplicate({ organization, alert: alert.id }).url,
            {},
            alertActionVisit(alert.name),
        );

    return (
        <tr className="relative h-[68px] border-t border-divider text-[13px]/[18px] font-medium text-body transition-colors first:border-t-0 focus-within:bg-accent/60 hover:bg-accent/60">
            <td className={ALERT_CELL_CLASSES}>
                <Link
                    href={editUrl}
                    {...SHEET_VISIT}
                    className="block rounded-sm after:absolute after:inset-0 after:content-[''] focus-visible:outline-none focus-visible:after:rounded-sm focus-visible:after:ring-2 focus-visible:after:ring-ring focus-visible:after:ring-inset"
                >
                    <TwoLine title={alert.name} meta={alert.triggerSummary} />
                </Link>
            </td>
            <td className={ALERT_CELL_CLASSES}>
                <Badge variant="tint" className="max-w-full">
                    <TypeIcon aria-hidden="true" />
                    <span className="truncate">{alert.typeLabel}</span>
                </Badge>
            </td>
            <td className={ALERT_CELL_CLASSES}>
                <TwoLine
                    title={alert.projectsLabel}
                    meta={`${alert.peopleLabel} · reaches ${alert.reachLabel}`}
                />
            </td>
            <td className={ALERT_CELL_CLASSES}>
                <span className="block truncate" title={alert.notifiesLabel}>
                    {alert.notifiesLabel}
                </span>
            </td>
            <td className={`${ALERT_CELL_CLASSES} relative z-10`}>
                <Switch
                    checked={alert.active}
                    onCheckedChange={setActive}
                    aria-label={`${alert.active ? 'Pause' : 'Resume'} ${alert.name}`}
                    className="h-4 w-7 [&>span]:size-3 [&>span[data-state=checked]]:translate-x-3.5"
                />
            </td>
            <td className={`${ALERT_CELL_CLASSES} relative z-10`}>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button type="button" variant="ghost" size="icon-sm">
                            <MoreHorizontal aria-hidden="true" />
                            <span className="sr-only">{`Actions for ${alert.name}`}</span>
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuItem asChild>
                            <Link href={editUrl} {...SHEET_VISIT}>
                                <Pencil aria-hidden="true" />
                                Edit
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem onClick={duplicateAlert}>
                            <Copy aria-hidden="true" />
                            Duplicate
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            onClick={() => setActive(!alert.active)}
                        >
                            {alert.active ? (
                                <Pause aria-hidden="true" />
                            ) : (
                                <Play aria-hidden="true" />
                            )}
                            {alert.active ? 'Pause' : 'Resume'}
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            variant="destructive"
                            onClick={() => onDelete(alert)}
                        >
                            <Trash2 aria-hidden="true" />
                            Delete
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </td>
        </tr>
    );
}

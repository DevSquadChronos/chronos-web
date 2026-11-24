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
import { useTranslation } from 'react-i18next';
import TruncatedText from '@/components/truncated-text';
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
import { TableCell, TableRow } from '@/components/ui/table';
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
            <TruncatedText
                text={title}
                className="truncate text-sm/5 font-semibold text-foreground"
            />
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
    const { t } = useTranslation();
    const TypeIcon = TYPE_ICONS[alert.type];
    const editUrl = alertsEdit(
        { organization, alert: alert.id },
        { query },
    ).url;
    const failureMessage = t('alerts.errors.updateFailed', {
        name: alert.name,
    });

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
                alertActionVisit(failureMessage),
            );

    const duplicateAlert = () =>
        router.post(
            duplicate({ organization, alert: alert.id }).url,
            {},
            alertActionVisit(failureMessage),
        );

    return (
        <TableRow className="relative h-[68px] focus-within:bg-accent/60 hover:bg-accent/60">
            <TableCell className="py-3">
                <Link
                    href={editUrl}
                    {...SHEET_VISIT}
                    className="block rounded-sm after:absolute after:inset-0 after:content-[''] focus-visible:outline-none focus-visible:after:rounded-sm focus-visible:after:ring-2 focus-visible:after:ring-ring focus-visible:after:ring-inset"
                >
                    <TwoLine title={alert.name} meta={alert.triggerSummary} />
                </Link>
            </TableCell>
            <TableCell className="py-3">
                <Badge variant="tint" className="max-w-full">
                    <TypeIcon aria-hidden="true" />
                    <span className="truncate">{alert.typeLabel}</span>
                </Badge>
            </TableCell>
            <TableCell className="py-3">
                <TwoLine
                    title={alert.projectsLabel}
                    meta={t('alerts.row.reaches', {
                        people: alert.peopleLabel,
                        count: alert.reach,
                    })}
                />
            </TableCell>
            <TableCell className="py-3">
                <TruncatedText text={alert.notifiesLabel} />
            </TableCell>
            <TableCell className="relative z-10 py-3">
                <Switch
                    checked={alert.active}
                    onCheckedChange={setActive}
                    aria-label={
                        alert.active
                            ? t('alerts.row.pauseNamed', { name: alert.name })
                            : t('alerts.row.resumeNamed', { name: alert.name })
                    }
                    className="h-4 w-7 [&>span]:size-3 [&>span[data-state=checked]]:translate-x-3.5"
                />
            </TableCell>
            <TableCell className="relative z-10 py-3">
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button type="button" variant="ghost" size="icon-sm">
                            <MoreHorizontal aria-hidden="true" />
                            <span className="sr-only">
                                {t('alerts.row.actionsFor', {
                                    name: alert.name,
                                })}
                            </span>
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuItem asChild>
                            <Link href={editUrl} {...SHEET_VISIT}>
                                <Pencil aria-hidden="true" />
                                {t('common.edit')}
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem onClick={duplicateAlert}>
                            <Copy aria-hidden="true" />
                            {t('alerts.row.duplicate')}
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            onClick={() => setActive(!alert.active)}
                        >
                            {alert.active ? (
                                <Pause aria-hidden="true" />
                            ) : (
                                <Play aria-hidden="true" />
                            )}
                            {alert.active
                                ? t('alerts.row.pause')
                                : t('alerts.row.resume')}
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            variant="destructive"
                            onClick={() => onDelete(alert)}
                        >
                            <Trash2 aria-hidden="true" />
                            {t('common.delete')}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </TableCell>
        </TableRow>
    );
}

import { router } from '@inertiajs/react';
import {
    CalendarDays,
    Check,
    MoreHorizontal,
    RotateCcw,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import ExpandButton from '@/components/expand-button';
import SecurityEventDetails from '@/components/security/security-event-details';
import TruncatedText from '@/components/truncated-text';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { TableCell, TableRow } from '@/components/ui/table';
import UserAvatar from '@/components/user-avatar';
import { useFormat } from '@/lib/format';
import {
    SEVERITY_BADGES,
    STATUS_BADGES,
    TYPE_BADGES,
    formatEventTime,
    securityStatusVisit,
} from '@/lib/security';
import { update } from '@/routes/security/events';
import { update as updateDay } from '@/routes/time/day';
import type {
    SecurityEventRow as SecurityEvent,
    SecurityPageProps,
    SecuritySeverity,
    SecurityStatus,
    SecurityType,
} from '@/types/security';

export const SECURITY_COLUMNS = 8;

type Props = {
    readonly event: SecurityEvent;
    readonly organization: string;
    readonly timezone: string;
};

type StatusProps = SecurityPageProps & { securityOpenEvents: number | null };

const SEVERITY_KEYS: Record<SecuritySeverity, string> = {
    high: 'High',
    medium: 'Medium',
    low: 'Low',
};

const STATUS_KEYS: Record<SecurityStatus, string> = {
    open: 'Open',
    reviewed: 'Reviewed',
    dismissed: 'Dismissed',
};

const TYPE_KEYS: Record<SecurityType, string> = {
    command: 'Command',
    device: 'Device',
    pattern: 'Pattern',
};

const countsAsOpen = (status: SecurityStatus) => (status === 'open' ? 1 : 0);

export default function SecurityEventRow({
    event,
    organization,
    timezone,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useFormat();
    const [expanded, setExpanded] = useState(false);
    const severity = SEVERITY_BADGES[event.severity];
    const status = STATUS_BADGES[event.status];
    const type = TYPE_BADGES[event.type];
    const TypeIcon = type.icon;
    const panelId = `security-event-${event.id}-details`;

    const changeStatus = (next: SecurityStatus) => {
        const openDelta = countsAsOpen(next) - countsAsOpen(event.status);

        router
            .optimistic<StatusProps>((props) => ({
                events: {
                    ...props.events,
                    data: props.events.data.map((row) =>
                        row.id === event.id ? { ...row, status: next } : row,
                    ),
                },
                summary: {
                    ...props.summary,
                    open: props.summary.open + openDelta,
                    openHigh:
                        props.summary.openHigh +
                        (event.severity === 'high' ? openDelta : 0),
                },
                securityOpenEvents:
                    props.securityOpenEvents === null
                        ? null
                        : props.securityOpenEvents + openDelta,
            }))
            .patch(
                update({ organization, event: event.id }).url,
                { status: next },
                securityStatusVisit(),
            );
    };

    const openDay = () => {
        if (event.day !== null) {
            router.put(updateDay({ organization }).url, event.day);
        }
    };

    const hasActions = event.canChangeStatus || event.day !== null;

    return (
        <>
            <TableRow className="h-15 hover:bg-accent/60">
                <TableCell className="py-3">
                    <ExpandButton
                        panelId={panelId}
                        expanded={expanded}
                        label={event.title}
                        onToggle={() => setExpanded((open) => !open)}
                    />
                </TableCell>
                <TableCell className="py-3 text-sm/5 font-medium whitespace-nowrap text-muted-foreground tabular-nums">
                    <time dateTime={event.startedAt}>
                        {formatEventTime(event.startedAt, timezone, locale)}
                    </time>
                </TableCell>
                <TableCell className="py-3">
                    <Badge variant={severity.variant}>
                        {t(SEVERITY_KEYS[event.severity])}
                    </Badge>
                </TableCell>
                <TableCell className="py-3">
                    <Badge variant="tint" className="max-w-full">
                        <TypeIcon aria-hidden="true" />
                        <span className="truncate">
                            {t(TYPE_KEYS[event.type])}
                        </span>
                    </Badge>
                </TableCell>
                <TableCell className="py-3">
                    <TruncatedText
                        text={event.title}
                        className="truncate text-sm/5 font-semibold text-foreground"
                    />
                </TableCell>
                <TableCell className="py-3">
                    <div className="flex min-w-0 items-center gap-2">
                        <UserAvatar user={event.person} size="sm" />
                        <TruncatedText
                            text={event.person.name}
                            className="truncate text-sm/5 font-medium text-foreground"
                        />
                    </div>
                </TableCell>
                <TableCell className="py-3">
                    <Badge variant={status.variant}>
                        {t(STATUS_KEYS[event.status])}
                    </Badge>
                </TableCell>
                <TableCell className="py-3">
                    {hasActions && (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon-sm"
                                >
                                    <MoreHorizontal aria-hidden="true" />
                                    <span className="sr-only">
                                        {t('Actions for {{title}}', {
                                            title: event.title,
                                        })}
                                    </span>
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                {event.canChangeStatus &&
                                    (event.status === 'open' ? (
                                        <>
                                            <DropdownMenuItem
                                                onClick={() =>
                                                    changeStatus('reviewed')
                                                }
                                            >
                                                <Check aria-hidden="true" />
                                                {t('Mark as reviewed')}
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                onClick={() =>
                                                    changeStatus('dismissed')
                                                }
                                            >
                                                <X aria-hidden="true" />
                                                {t('Dismiss')}
                                            </DropdownMenuItem>
                                        </>
                                    ) : (
                                        <DropdownMenuItem
                                            onClick={() => changeStatus('open')}
                                        >
                                            <RotateCcw aria-hidden="true" />
                                            {t('Reopen')}
                                        </DropdownMenuItem>
                                    ))}
                                {event.day !== null && (
                                    <DropdownMenuItem onClick={openDay}>
                                        <CalendarDays aria-hidden="true" />
                                        {t("Open {{name}}'s day", {
                                            name: event.person.name,
                                        })}
                                    </DropdownMenuItem>
                                )}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                </TableCell>
            </TableRow>
            {expanded && (
                <TableRow
                    id={panelId}
                    className="bg-muted/40 hover:bg-muted/40"
                >
                    <TableCell colSpan={SECURITY_COLUMNS} className="py-4">
                        <div className="@container ps-12">
                            <SecurityEventDetails
                                event={event}
                                timezone={timezone}
                            />
                        </div>
                    </TableCell>
                </TableRow>
            )}
        </>
    );
}
